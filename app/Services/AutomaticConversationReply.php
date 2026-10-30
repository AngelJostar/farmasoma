<?php

namespace App\Services;

use App\Jobs\SendAutomaticConversationReply;
use App\Models\Activity;
use App\Models\AutomaticReplyRun;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\ConversationAccess;
use App\Support\QuestionResourceReply;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class AutomaticConversationReply
{
    public const HANDOFF_ACKNOWLEDGEMENT = 'Te voy a canalizar con un asesor humano para que continúe con tu atención. Gracias por tu paciencia.';

    /** Called inside the receiver transaction, after storing a new inbound message. */
    public function enqueue(Message $source, Conversation $conversation, Company $company): void
    {
        if ($conversation->ai_mode !== 'automatic' || $conversation->ai_paused || ! ($conversation->agentSettings()['enabled'] ?? false)
            || $conversation->marketing_opted_out_at
            || $conversation->agentCampaign()?->status !== 'active') {
            return;
        }
        $user = User::find($conversation->ai_activated_by);
        $run = new AutomaticReplyRun([
            'conversation_id' => $conversation->id,
            'source_message_id' => $source->id,
            'user_id' => $user?->id,
            'revision' => $conversation->ai_revision,
            'assigned_to' => $conversation->assigned_to,
            'settings_hash' => self::settingsHash($company, $conversation),
            'request_id' => (string) Str::uuid(),
            'status' => 'queued',
        ]);
        if (! $user || ! self::allows($run, $company, $conversation, $user, $source)) {
            return;
        }
        if (AutomaticReplyRun::where('source_message_id', $source->id)->exists()) {
            return;
        }
        if ($this->requestsHuman($source)) {
            $requestedAt = now();
            $conversation->update(['ai_mode' => 'supervised', 'ai_paused' => false, 'ai_revision' => $conversation->ai_revision + 1, 'ai_mode_changed_at' => $requestedAt]);
            $run->revision = $conversation->ai_revision;
            $source->update(['metadata' => array_replace($source->metadata ?? [], ['handoff' => [
                'status' => 'pending',
                'requested_at' => $requestedAt->toIso8601String(),
                'revision' => $run->revision,
                'acknowledgement_request_id' => $run->request_id,
            ]])]);
            Activity::create([
                'company_id' => $company->id, 'campaign_id' => $source->campaign_id,
                'type' => 'human_handoff_requested', 'description' => 'El contacto solicitó atención de un asesor.',
                'metadata' => ['conversation_id' => $conversation->id, 'source_message_id' => $source->id],
            ]);
        }
        if (! self::queueReady()) {
            $run->fill(['status' => 'cancelled', 'failure_code' => 'queue_config_invalid'])->save();
            return;
        }
        $run->save();
        // With the same database connection, the job becomes visible only when this transaction commits.
        // This avoids a webhook commit succeeding while its queue insertion is lost.
        SendAutomaticConversationReply::dispatch($run->id)->beforeCommit();
    }

    public function process(int $runId): void
    {
        $claim = DB::transaction(function () use ($runId) {
            $reference = AutomaticReplyRun::find($runId);
            if (! $reference) {
                return null;
            }
            $referenceConversation = Conversation::find($reference->conversation_id);
            if (! $referenceConversation) {
                return null;
            }
            $company = Company::whereKey($referenceConversation->company_id)->lockForUpdate()->first();
            $campaign = $referenceConversation->campaign_id ? Campaign::whereKey($referenceConversation->campaign_id)->where('company_id', $referenceConversation->company_id)->lockForUpdate()->first() : null;
            $conversation = Conversation::whereKey($reference->conversation_id)->lockForUpdate()->first();
            $conversation?->setRelation('campaign', $campaign);
            $run = AutomaticReplyRun::whereKey($runId)->lockForUpdate()->first();
            // An interrupted or ambiguous run is never replayed, even if a queue job is redelivered.
            if (! $run || $run->status !== 'queued') {
                return null;
            }
            $user = User::find($run->user_id);
            $source = Message::find($run->source_message_id);
            if (! $company || ! $conversation || ! $user || ! $source || ! self::allowsRun($run, $company, $conversation, $user, $source)) {
                $run->update(['status' => 'cancelled', 'failure_code' => 'conversation_changed']);
                return null;
            }
            if ((! self::isHandoff($run, $source) && ! QuestionResourceReply::requested($source) && ! filled(config('ai.api_key'))) || ! app(WhatsAppSender::class)->status($conversation)['ready']) {
                $run->update(['status' => 'cancelled', 'failure_code' => 'connection_not_ready']);
                return null;
            }
            $run->update(['status' => 'processing']);
            return [$run, $conversation, $user, $source];
        });
        if (! $claim) {
            return;
        }
        [$run, $conversation, $user, $source] = $claim;
        try {
            if (self::isHandoff($run, $source)) {
                // This confirms receipt only. Human takeover is still pending and AI stays supervised.
                $message = app(WhatsAppSender::class)->send($user, $conversation, self::HANDOFF_ACKNOWLEDGEMENT, $run->request_id, null, $run);
            } else {
                $draft = app(ConversationAssistant::class)->generateAutomatic($conversation, $user, $source, (int) $run->revision);
                $run->update(['draft_id' => $draft->id]);
                $message = app(WhatsAppSender::class)->send($user, $conversation, $draft->body, $run->request_id, $draft->id, $run);
            }
            $run->update(['message_id' => $message->id, 'status' => $message->delivery_status, 'failure_code' => $message->failure_code]);
        } catch (Throwable) {
            // Neither provider payloads nor exception strings are stored: they can contain credentials.
            $run->refresh();
            $message = $run->message_id ? Message::find($run->message_id) : null;
            $run->update([
                'status' => $message ? ($message->delivery_status === 'sending' ? 'unknown' : $message->delivery_status) : 'cancelled',
                'failure_code' => $message?->failure_code ?? 'generation_or_control_changed',
            ]);
        }
    }

    public static function queueReady(): bool
    {
        return config('queue.connections.database.driver') === 'database'
            && (config('queue.connections.database.connection') ?: config('database.default')) === config('database.default');
    }

    public static function settingsHash(Company $company, ?Conversation $conversation = null): string
    {
        return hash('sha256', json_encode(['campaign_id' => $conversation?->campaign_id, 'settings' => $conversation?->agentSettings() ?? []], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public static function isHandoff(AutomaticReplyRun $run, Message $source): bool
    {
        // The receiver creates this marker locally; webhook metadata is never copied into it.
        return (int) $source->id === (int) $run->source_message_id
            && data_get($source->metadata, 'handoff.acknowledgement_request_id') === $run->request_id;
    }

    public static function allowsRun(AutomaticReplyRun $run, Company $company, Conversation $conversation, User $user, Message $source): bool
    {
        return self::isHandoff($run, $source)
            ? self::allowsHandoff($run, $company, $conversation, $user, $source)
            : self::allows($run, $company, $conversation, $user, $source);
    }

    private static function allowsHandoff(AutomaticReplyRun $run, Company $company, Conversation $conversation, User $user, Message $source): bool
    {
        $conversation->setRelation('company', $company);
        return $conversation->ai_mode === 'supervised' && ! $conversation->ai_paused
            && ($conversation->agentSettings()['enabled'] ?? false)
            && ! $conversation->marketing_opted_out_at
            && $conversation->agentCampaign()?->status === 'active'
            && (int) $conversation->company_id === (int) $company->id
            && (int) $run->conversation_id === (int) $conversation->id
            && (int) $source->conversation_id === (int) $conversation->id
            && $source->direction === 'in' && filled($source->provider_id)
            && (int) $conversation->ai_activated_by === (int) $user->id
            && (int) $run->user_id === (int) $user->id
            && (int) $conversation->ai_revision === (int) $run->revision
            && (int) $conversation->assigned_to === (int) $run->assigned_to
            && hash_equals($run->settings_hash, self::settingsHash($company, $conversation))
            && ConversationAccess::canReply($user, $conversation)
            && data_get($source->metadata, 'handoff.status') === 'pending'
            && (int) data_get($source->metadata, 'handoff.revision') === (int) $run->revision
            && filled(data_get($source->metadata, 'handoff.requested_at'))
            && $run->draft_id === null
            && (int) $source->id > (int) $conversation->ai_after_message_id
            && $source->sent_at && $source->sent_at->lte(now()) && $source->sent_at->gt(now()->subHours(24))
            // A follow-up from the contact must not silently cancel the acknowledgement.
            // Any human answer or takeover invalidates it before its send reservation.
            && ! $conversation->messages()->where('direction', 'out')->where('id', '>', $source->id)->exists();
    }

    public static function allows(AutomaticReplyRun $run, Company $company, Conversation $conversation, User $user, Message $source): bool
    {
        $conversation->setRelation('company', $company);
        if ($conversation->ai_mode !== 'automatic' || $conversation->ai_paused
            || ! ($conversation->agentSettings()['enabled'] ?? false)
            || $conversation->marketing_opted_out_at
            || $conversation->agentCampaign()?->status !== 'active'
            || (int) $conversation->company_id !== (int) $company->id
            || (int) $run->conversation_id !== (int) $conversation->id
            || (int) $source->conversation_id !== (int) $conversation->id
            || (int) $source->id !== (int) $run->source_message_id
            || $source->direction !== 'in' || ! filled($source->provider_id)
            || (int) $conversation->ai_activated_by !== (int) $user->id
            || (int) $run->user_id !== (int) $user->id
            || (int) $conversation->ai_revision !== (int) $run->revision
            || (int) $conversation->assigned_to !== (int) $run->assigned_to
            || ! hash_equals($run->settings_hash, self::settingsHash($company, $conversation))
            || ! ConversationAccess::canReply($user, $conversation)
            || (int) $source->id <= (int) $conversation->ai_after_message_id
            || ! $conversation->ai_mode_changed_at || ! $source->sent_at
            || $source->sent_at->lt(Carbon::parse($conversation->ai_mode_changed_at))
            || $source->sent_at->gt(now()) || $source->sent_at->lte(now()->subHours(24))) {
            return false;
        }
        $latest = $conversation->messages()->where('direction', 'in')->reorder()->orderByDesc('sent_at')->orderByDesc('id')->value('id');
        $latestArrival = $conversation->messages()->where('direction', 'in')->max('id');
        return (int) $latest === (int) $source->id && (int) $latestArrival === (int) $source->id
            && ! $conversation->messages()->where('direction', 'out')->where('id', '>', $source->id)->exists();
    }

    private function requestsHuman(Message $source): bool
    {
        if (QuestionResourceReply::requested($source)) {
            return false;
        }
        if (data_get($source->metadata, 'question_reply.action') === 'handoff') {
            return true;
        }
        $text = Str::ascii(mb_strtolower(trim((string) $source->body)));
        return preg_match('/\b(?:(?:hablar|conversar|comunicarme|contactar|comunicame|pasame|conectame)(?:\s+(?:con|a))?|quiero|necesito|prefiero)\s+(?:(?:un|una|el|la)\s+)?(?:asesor|humano|persona|agente humano|operador)\b/u', $text) === 1
            || preg_match('/^(?:un |una )?(?:asesor|humano|persona|agente humano|operador)(?: por favor)?[.!?]*$/u', $text) === 1;
    }
}

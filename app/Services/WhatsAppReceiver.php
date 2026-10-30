<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Support\Marketing;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WhatsAppReceiver
{
    public function company(): ?Company
    {
        $key = (string) config('whatsapp.company_key');

        return Company::where('source_key', $key)->orWhere('slug', $key)->first() ?? (ctype_digit($key) ? Company::find($key) : null);
    }

    private function defaultCampaign(Company $company): ?Campaign
    {
        $key = (string) config('whatsapp.default_campaign_key');

        return $key === '' ? null : Campaign::where('company_id', $company->id)->where(fn ($q) => $q->where('source_key', $key)->orWhere('id', ctype_digit($key) ? (int) $key : 0))->first();
    }

    public function status(?Company $selected = null): array
    {
        $company = $this->company();
        $missing = [];
        foreach (['app_id' => 'META_APP_ID', 'app_secret' => 'META_APP_SECRET', 'verify_token' => 'WHATSAPP_VERIFY_TOKEN', 'phone_number_id' => 'WHATSAPP_PHONE_NUMBER_ID', 'waba_id' => 'WHATSAPP_BUSINESS_ACCOUNT_ID'] as $key => $env) {
            if (! filled(config('whatsapp.'.$key))) {
                $missing[] = $env;
            }
        }
        if (! $company) {
            $missing[] = 'WHATSAPP_COMPANY_ID';
        }
        if ($company && filled(config('whatsapp.default_campaign_key')) && ! $this->defaultCampaign($company)) {
            $missing[] = 'WHATSAPP_DEFAULT_CAMPAIGN_ID';
        }
        $configured = count($missing) === 0;
        $url = Marketing::safeUrl(config('whatsapp.public_base_url'));
        $host = $url ? parse_url($url, PHP_URL_HOST) : '';
        $public = $url && parse_url($url, PHP_URL_SCHEME) === 'https' && ! in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true) && (! filter_var($host, FILTER_VALIDATE_IP) || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        if (! $public) {
            $missing[] = 'PUBLIC_BASE_URL';
        }
        $messages = Message::where('direction', 'in')->whereHas('conversation', fn ($q) => $q->where('company_id', $company?->id ?? 0)->where('phone_number_id', (string) config('whatsapp.phone_number_id')));
        $last = (clone $messages)->max('received_at');
        $assigned = $selected === null || $selected->id === $company?->id;
        $ready = $configured && $public && $assigned;

        return ['configured' => $configured, 'ready' => $ready, 'public' => $public, 'assigned' => $assigned, 'missing' => $missing, 'label' => (! $configured || ! $public) ? 'Configuración pendiente' : (! $assigned ? 'Asignado a otra empresa' : ($last ? 'Recibiendo mensajes' : 'Preparado para recibir')), 'count' => $messages->count(), 'conversations' => Conversation::where('company_id', $company?->id ?? 0)->where('phone_number_id', (string) config('whatsapp.phone_number_id'))->count(), 'last' => $last, 'webhook' => $public ? rtrim($url, '/').'/api/webhooks/whatsapp' : null, 'app_id' => config('whatsapp.app_id'), 'phone_id' => config('whatsapp.phone_number_id'), 'waba_id' => config('whatsapp.waba_id'), 'company' => $company?->name];
    }

    private function text($value, int $length = 12000): string
    {
        return is_string($value) ? mb_substr($value, 0, $length) : '';
    }

    private function referral(array $message): ?array
    {
        if (! is_array($message['referral'] ?? null)) {
            return null;
        }
        $source = $message['referral'];
        $output = [];
        foreach (['source_id', 'source_type', 'headline', 'body', 'ctwa_clid'] as $key) {
            if ($text = $this->text($source[$key] ?? null, in_array($key, ['headline', 'body']) ? 5000 : 2000)) {
                $output[$key] = $text;
            }
        }
        if ($url = Marketing::safeUrl($this->text($source['source_url'] ?? null, 2000))) {
            $output['source_url'] = $url;
        }

        return $output ?: null;
    }

    private function attribution(?array $referral, Company $company): array
    {
        if (($referral['source_type'] ?? null) === 'ad' && filled($referral['source_id'] ?? null)) {
            $matches = Campaign::where('company_id', $company->id)->get()->filter(fn ($c) => in_array((string) $referral['source_id'], array_map('strval', $c->meta_ad_ids ?? []), true));
            if ($matches->count() === 1) {
                return [$matches->first()->id, 'meta_ad_id'];
            }
            if ($matches->count() > 1) {
                return [null, 'ambiguous'];
            }
        }
        if ($referral) {
            return [null, 'none'];
        }
        $default = $this->defaultCampaign($company);

        return [$default?->id, $default ? 'default' : 'none'];
    }

    private function content(array $message): array
    {
        $type = $this->text($message['type'] ?? null, 40);
        if (! preg_match('/^[a-z0-9_]{1,40}$/', $type)) {
            $type = 'unknown';
        }
        $metadata = [];
        if ($type === 'text') {
            return [$type, $this->text(data_get($message, 'text.body')), $metadata];
        }
        if (in_array($type, ['image', 'video', 'audio', 'document', 'sticker'], true)) {
            foreach (['id' => 'media_id', 'mime_type' => 'mime_type', 'sha256' => 'sha256', 'filename' => 'filename', 'caption' => 'caption'] as $from => $to) {
                if ($value = $this->text(data_get($message, $type.'.'.$from), $from === 'caption' ? 5000 : 300)) {
                    $metadata[$to] = $value;
                }
            }
            $label = ['image' => 'Imagen', 'video' => 'Video', 'audio' => 'Audio', 'document' => 'Documento', 'sticker' => 'Sticker'][$type];

            return [$type, $label.(isset($metadata['filename']) ? ': '.$metadata['filename'] : '').(isset($metadata['caption']) ? ' · '.$metadata['caption'] : ''), $metadata];
        }
        if ($type === 'location') {
            foreach (['latitude' => 90, 'longitude' => 180] as $key => $limit) {
                $value = data_get($message, 'location.'.$key);
                if (is_numeric($value) && abs((float) $value) <= $limit) {
                    $metadata[$key] = (float) $value;
                }
            }
            foreach (['name', 'address'] as $key) {
                if ($value = $this->text(data_get($message, 'location.'.$key), 500)) {
                    $metadata[$key] = $value;
                }
            }

            return [$type, 'Ubicación'.(isset($metadata['name']) ? ': '.$metadata['name'] : '').(isset($metadata['address']) ? ' · '.$metadata['address'] : ''), $metadata];
        }
        if ($type === 'button') {
            return [$type, $this->text(data_get($message, 'button.text'), 1000) ?: 'Respuesta de botón', ['reply_id' => $this->text(data_get($message, 'button.payload'), 2000)]];
        }
        if ($type === 'interactive') {
            $subtype = data_get($message, 'interactive.type');
            if (in_array($subtype, ['button_reply', 'list_reply'], true)) {
                $reply = data_get($message, 'interactive.'.$subtype, []);

                return [$type, $this->text($reply['title'] ?? null, 1000) ?: 'Respuesta interactiva', ['reply_id' => $this->text($reply['id'] ?? null, 2000), 'description' => $this->text($reply['description'] ?? null, 1000)]];
            }
        }

        return [$type, 'Contenido recibido (vista previa no disponible)', ['content_available' => false]];
    }

    public function receive(array $payload): array
    {
        abort_unless(($payload['object'] ?? null) === 'whatsapp_business_account' && is_array($payload['entry'] ?? null), 400);
        abort_unless($this->status()['configured'], 503, 'Recepción de WhatsApp no configurada.');
        abort_if(count($payload['entry']) > 100, 413);
        $counts = ['received' => 0, 'duplicates' => 0, 'ignored' => 0, 'statuses' => 0];
        foreach ($payload['entry'] as $entry) {
            if (! is_array($entry) || (string) ($entry['id'] ?? '') !== (string) config('whatsapp.waba_id') || ! is_array($entry['changes'] ?? null)) {
                $counts['ignored']++;

                continue;
            }
            abort_if(count($entry['changes']) > 100, 413);
            foreach ($entry['changes'] as $change) {
                $value = is_array($change) ? ($change['value'] ?? null) : null;
                if (! is_array($value) || ($change['field'] ?? '') !== 'messages' || ($value['messaging_product'] ?? '') !== 'whatsapp' || (string) data_get($value, 'metadata.phone_number_id') !== (string) config('whatsapp.phone_number_id')) {
                    $counts['ignored']++;

                    continue;
                }
                if (! is_array($value['messages'] ?? null) && ! is_array($value['statuses'] ?? null)) {
                    $counts['ignored']++;

                    continue;
                }
                $statuses = is_array($value['statuses'] ?? null) ? $value['statuses'] : [];
                abort_if(count($statuses) > 100, 413);
                foreach ($statuses as $status) {
                    $counts[is_array($status) ? $this->storeStatus($status) : 'ignored']++;
                }
                $messages = is_array($value['messages'] ?? null) ? $value['messages'] : [];
                abort_if(count($messages) > 100, 413);
                foreach ($messages as $message) {
                    if (! is_array($message)) {
                        $counts['ignored']++;

                        continue;
                    }
                    $result = $this->store($message, is_array($value['contacts'] ?? null) ? $value['contacts'] : []);
                    $counts[$result]++;
                }
            }
        }

        return $counts;
    }

    private function storeStatus(array $status): string
    {
        $id = $this->text($status['id'] ?? null, 256);
        $recipient = $this->text($status['recipient_id'] ?? null, 80);
        $state = $status['status'] ?? null;
        $timestamp = $status['timestamp'] ?? null;
        $requestId = $status['biz_opaque_callback_data'] ?? null;
        if ($id === '' || strlen($id) > 255 || ! preg_match('/^[0-9]{5,20}$/', $recipient) || ! in_array($state, ['sent', 'delivered', 'read', 'failed'], true) || ! is_numeric($timestamp) || (float) $timestamp <= 0 || (float) $timestamp > now()->addMinutes(5)->timestamp) {
            return 'ignored';
        }
        $query = Message::where('direction', 'out')->whereHas('conversation', fn ($q) => $q
            ->where('company_id', $this->company()->id)
            ->where('channel', 'whatsapp')->where('phone_number_id', (string) config('whatsapp.phone_number_id'))
            ->where('wa_id', $recipient));
        $message = (clone $query)->where('provider_id', $id)->first();
        if (! $message && is_string($requestId) && Str::isUuid($requestId)) {
            $message = $query->whereNull('provider_id')->where('request_id', strtolower($requestId))->first();
        }
        if (! $message) {
            return 'ignored';
        }

        return DB::transaction(function () use ($message, $id, $state, $timestamp, $status, $recipient) {
            $conversation = Conversation::whereKey($message->conversation_id)->lockForUpdate()->firstOrFail();
            $message = Message::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ((int) $conversation->company_id !== (int) $this->company()->id || $conversation->channel !== 'whatsapp' || (string) $conversation->phone_number_id !== (string) config('whatsapp.phone_number_id') || (string) $conversation->wa_id !== $recipient) {
                return 'ignored';
            }
            if (($message->provider_id !== null && $message->provider_id !== $id) || Message::where('provider_id', $id)->whereKeyNot($message->id)->exists() || (int) $timestamp < $message->created_at->timestamp - 60) {
                return 'ignored';
            }
            $rank = ['sending' => 0, 'unknown' => 0, 'sent' => 1, 'failed' => 2, 'delivered' => 3, 'read' => 4];
            if (($rank[$message->delivery_status] ?? 0) >= $rank[$state]) {
                return 'duplicates';
            }
            $code = data_get($status, 'errors.0.code');
            $safeCode = is_int($code) || (is_string($code) && preg_match('/^[0-9]{1,12}$/', $code)) ? 'meta_'.$code : 'delivery_failed';
            $message->update(['provider_id' => $id, 'delivery_status' => $state, 'failure_code' => $state === 'failed' ? $safeCode : null]);
            if ($state !== 'failed') {
                WhatsAppSender::recordAccepted($message, $conversation);
            }

            return 'statuses';
        });
    }

    private function verifiedQuestionReply(array $metadata, string $context, Conversation $conversation, Carbon $sent): ?array
    {
        $replyId = $metadata['reply_id'] ?? '';
        if (! is_string($replyId) || ! preg_match('/^fmq:([1-9][0-9]*):([a-zA-Z0-9_-]{1,64})$/', $replyId, $match) || $context === '') {
            return null;
        }
        $outgoing = $conversation->messages()->whereKey($match[1])->where('direction', 'out')
            ->where('type', 'interactive')->where('provider_id', $context)
            ->whereIn('delivery_status', ['sent', 'delivered', 'read'])->first();
        if (! $outgoing || ! $conversation->campaign_id || (int) $outgoing->campaign_id !== (int) $conversation->campaign_id
            || ! $outgoing->sent_at || $sent->lt($outgoing->sent_at) || $sent->gt(now()->addMinute())) {
            return null;
        }
        $interactive = data_get($outgoing->metadata, 'interactive');
        if (! is_array($interactive) || ! is_array($interactive['buttons'] ?? null)) {
            return null;
        }
        foreach ($interactive['buttons'] as $button) {
            if (is_array($button) && ($button['id'] ?? null) === $match[2]
                && in_array($button['action'] ?? null, ['continue', 'handoff', 'stop', 'send_resource'], true)) {
                $reply = ['question_id' => $interactive['question_id'], 'button_id' => $button['id'],
                    'title' => $button['title'], 'action' => $button['action'], 'outgoing_message_id' => $outgoing->id];
                if ($button['action'] === 'send_resource') {
                    if (! is_int($button['resource_id'] ?? null) || $button['resource_id'] < 1
                        || ! is_string($button['caption'] ?? null) || trim($button['caption']) === ''
                        || mb_strlen($button['caption']) > 1024) {
                        return null;
                    }
                    $reply['resource_id'] = $button['resource_id'];
                    $reply['caption'] = $button['caption'];
                }
                return $reply;
            }
        }
        return null;
    }

    private function applyQuestionReply(Message $source, Conversation $conversation, Company $company): void
    {
        $action = data_get($source->metadata, 'question_reply.action');
        if (! $action || ! $source->sent_at || $source->sent_at->gt(now()) || $source->sent_at->lte(now()->subHours(24))) {
            return;
        }
        if ($action === 'stop') {
            $conversation->update(['marketing_opted_out_at' => now(), 'ai_mode' => 'off', 'ai_paused' => true,
                'ai_activated_by' => null, 'ai_revision' => $conversation->ai_revision + 1,
                'ai_after_message_id' => $source->id, 'ai_mode_changed_at' => now()]);
            Activity::create(['company_id' => $company->id, 'campaign_id' => $conversation->campaign_id,
                'type' => 'commercial_followup_stopped', 'description' => 'El contacto eligió detener el seguimiento comercial.',
                'metadata' => ['conversation_id' => $conversation->id, 'source_message_id' => $source->id]]);
        } elseif ($action === 'handoff' && $conversation->aiMode() !== 'automatic') {
            // Supervised/off stays under human control; no unsolicited automatic acknowledgement.
            $metadata = $source->metadata ?? [];
            $metadata['handoff'] = ['status' => 'pending', 'requested_at' => now()->toIso8601String(), 'revision' => $conversation->ai_revision];
            $source->update(['metadata' => $metadata]);
            Activity::create(['company_id' => $company->id, 'campaign_id' => $conversation->campaign_id,
                'type' => 'human_handoff_requested', 'description' => 'El contacto solicitó atención de un asesor.',
                'metadata' => ['conversation_id' => $conversation->id, 'source_message_id' => $source->id]]);
        }
    }

    private function store(array $incoming, array $contacts): string
    {
        $id = $this->text($incoming['id'] ?? null, 256);
        $from = ltrim($this->text($incoming['from'] ?? null, 80), '+');
        $timestamp = $incoming['timestamp'] ?? null;
        if (! $id || strlen($id) > 255 || ! preg_match('/^[a-z0-9._:+-]{5,80}$/i', $from) || ! is_numeric($timestamp) || (float) $timestamp <= 0 || (float) $timestamp > 253402300799) {
            return 'ignored';
        }
        $sent = Carbon::createFromTimestampUTC((int) $timestamp);
        $contact = collect($contacts)->first(fn ($c) => is_array($c) && ltrim((string) ($c['wa_id'] ?? ''), '+') === $from);
        $name = $this->text(data_get($contact, 'profile.name'), 200) ?: $from;
        [$type,$body,$metadata] = $this->content($incoming);
        $referral = $this->referral($incoming);
        $replyContext = $this->text(data_get($incoming, 'context.id'), 255);

        return DB::transaction(function () use ($id, $from, $sent, $name, $type, $body, $metadata, $referral, $replyContext) {
            // The receiver and campaign editor lock the company to serialize attribution and duplicate checks.
            $company = Company::lockForUpdate()->findOrFail($this->company()->id);
            $receipt = hash('sha256', $id);
            if (DB::table('whatsapp_receipts')->where('message_id', $receipt)->exists() || Message::where('provider_id', $id)->exists()) {
                return 'duplicates';
            }
            [$campaignId,$attribution] = $this->attribution($referral, $company);
            $lead = Lead::where('company_id', $company->id)->where(fn ($q) => $q->where('wa_id', $from)->orWhere('phone', '+'.$from)->orWhere('phone', $from))->first();
            if (! $lead) {
                $lead = Lead::create(['company_id' => $company->id, 'campaign_id' => $campaignId, 'name' => $name, 'phone' => ctype_digit($from) ? '+'.$from : null, 'wa_id' => $from, 'provider' => 'whatsapp', 'source' => 'whatsapp', 'status' => 'nuevo', 'referral' => $referral, 'attribution' => $attribution]);
            } else {
                $lead->update(['wa_id' => $from]);
            }
            $conversation = Conversation::firstOrCreate(['company_id' => $company->id, 'phone_number_id' => (string) config('whatsapp.phone_number_id'), 'wa_id' => $from], ['lead_id' => $lead->id, 'campaign_id' => $campaignId, 'contact_name' => $name, 'channel' => 'whatsapp', 'source' => 'whatsapp', 'referral' => $referral, 'attribution' => $attribution]);
            if ($conversation->wasRecentlyCreated) {
                $settings = $conversation->agentSettings();
                $attentionMode = $conversation->agentAttentionMode();
                $mode = $conversation->agentCampaign()?->status === 'ended' || ! ($settings['enabled'] ?? false) ? 'off'
                    : ($attentionMode === 'per_conversation' ? 'supervised' : $attentionMode);
                if ($mode === 'automatic' && ! preg_match('/^[0-9]{5,20}$/', (string) $conversation->wa_id)) {
                    $mode = 'off';
                }
                $conversation->update([
                    'ai_mode' => $mode, 'ai_paused' => $mode === 'off',
                    'ai_activated_by' => $mode === 'automatic' ? ($settings['attention_activated_by'] ?? null) : null,
                    'ai_after_message_id' => 0,
                    // Use the activation time, not delivery time: the first message was sent before it arrived.
                    'ai_mode_changed_at' => $settings['attention_mode_changed_at'] ?? now()->startOfSecond(),
                ]);
            }
            $conversation = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
            $conversation->setRelation('company', $company);
            if (! $referral && $conversation->campaign_id && $conversation->agentCampaign()) {
                $campaignId = $conversation->campaign_id;
                $attribution = 'conversation';
            }
            if ($reply = $this->verifiedQuestionReply($metadata, $replyContext, $conversation, $sent)) {
                $campaignId = $conversation->campaign_id;
                $attribution = 'conversation';
                $metadata['question_reply'] = $reply;
                $body = $reply['title'];
            }
            $message = $conversation->messages()->create(['provider_id' => $id, 'campaign_id' => $campaignId, 'direction' => 'in', 'type' => $type, 'body' => $body, 'metadata' => $metadata, 'referral' => $referral, 'attribution' => $attribution, 'sent_at' => $sent, 'received_at' => now()]);
            $previous = null;
            foreach ($conversation->messages()->where('direction', 'in')->get() as $item) {
                if (! $item->referral && $previous && ! data_get($item->metadata, 'question_reply')) {
                    $item->update(['campaign_id' => $previous->campaign_id, 'attribution' => 'conversation']);
                }
                $previous = $item;
            }
            // Out-of-order deliveries keep the preview on the most recent message.
            $latest = $conversation->messages()->where(fn ($q) => $q->where('direction', 'in')->orWhereIn('delivery_status', ['sent', 'delivered', 'read']))->reorder()->orderByDesc('sent_at')->orderByDesc('id')->first();
            $conversation->update(['last_message' => $latest->body, 'last_message_at' => $latest->sent_at, 'unread_count' => $conversation->unread_count + 1]);
            DB::table('whatsapp_receipts')->insert(['message_id' => $receipt, 'received_at' => now()]);
            Activity::create(['company_id' => $company->id, 'campaign_id' => $message->fresh()->campaign_id, 'type' => 'whatsapp', 'description' => 'Mensaje recibido de '.$name]);
            $message->refresh();
            $this->applyQuestionReply($message, $conversation, $company);
            app(AutomaticConversationReply::class)->enqueue($message, $conversation, $company);

            return 'received';
        });
    }
}

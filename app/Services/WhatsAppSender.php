<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\AiReplyDraft;
use App\Models\AutomaticReplyRun;
use App\Models\Company;
use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Support\ConversationAccess;
use App\Support\ConversationQuestions;
use App\Support\ConversationResources;
use App\Support\QuestionResourceReply;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class WhatsAppSender
{
    public function __construct(private WhatsAppReceiver $receiver) {}

    public function status(Conversation $conversation): array
    {
        $company = $this->receiver->company();
        $last = $conversation->messages()->where('direction', 'in')->whereNotNull('sent_at')->reorder()->orderByDesc('sent_at')->orderByDesc('id')->first();
        $expires = $last?->sent_at?->copy()->addHours(24);
        $window = $last && $last->sent_at->lte(now()) && $expires->gt(now());
        $reason = null;
        if (! $company || $company->status !== 'active' || (int) $company->id !== (int) $conversation->company_id || $conversation->channel !== 'whatsapp' || (string) $conversation->phone_number_id !== (string) config('whatsapp.phone_number_id')) {
            $reason = 'Esta conversación no corresponde a la cuenta de WhatsApp configurada.';
        } elseif (! preg_match('/^[0-9]{5,20}$/', (string) $conversation->wa_id) || ! preg_match('/^[0-9]{1,30}$/', (string) config('whatsapp.phone_number_id'))) {
            $reason = 'El contacto o el número de WhatsApp no es válido para responder.';
        } elseif (! filled(config('whatsapp.access_token')) || ! preg_match('/^v[0-9]{1,3}\\.0$/', (string) config('whatsapp.api_version'))) {
            $reason = 'Falta configurar el acceso de envío de WhatsApp.';
        } elseif (! $window) {
            $reason = 'Para responder con texto, botones o archivos, el contacto debe enviar un nuevo mensaje dentro de las últimas 24 horas.';
        }

        return ['ready' => $reason === null, 'reason' => $reason, 'window_open' => (bool) $window, 'expires_at' => $expires?->toIso8601String()];
    }

    public function send(User $user, Conversation $conversation, string $body, string $requestId, ?int $draftId = null, ?AutomaticReplyRun $automaticRun = null, ?string $questionId = null): Message
    {
        ConversationAccess::authorize($user, $conversation);
        $body = trim(str_replace(["\r\n", "\r"], "\n", $body));
        $questionId = $questionId === '' ? null : $questionId;
        if ($body === '' || mb_strlen($body) > 4096) {
            throw ValidationException::withMessages(['body' => 'Escribe una respuesta de hasta 4096 caracteres.']);
        }
        $created = false;
        $resource = null;
        $attachmentContext = null;
        try {
            $message = DB::transaction(function () use ($user, $conversation, $body, $requestId, $draftId, $automaticRun, $questionId, &$created, &$resource, &$attachmentContext) {
                // Serialize reservations with inbound writes and company configuration changes.
                $company = Company::whereKey($conversation->company_id)->lockForUpdate()->firstOrFail();
                $conversation = Conversation::whereKey($conversation->id)->lockForUpdate()->firstOrFail();
                $conversation->setRelation('company', $company);
                $conversation->setRelation('campaign', $conversation->campaign_id ? Campaign::whereKey($conversation->campaign_id)->where('company_id', $company->id)->lockForUpdate()->first() : null);
                $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                ConversationAccess::authorize($user, $conversation);
                if ($existing = Message::where('request_id', $requestId)->lockForUpdate()->first()) {
                    return $this->existing($existing, $user, $conversation, $body, $draftId, $questionId);
                }
                $handoff = false;
                if ($automaticRun !== null) {
                    $automaticRun = AutomaticReplyRun::whereKey($automaticRun->id)->lockForUpdate()->firstOrFail();
                    $source = Message::whereKey($automaticRun->source_message_id)->lockForUpdate()->first();
                    $handoff = $source && AutomaticConversationReply::isHandoff($automaticRun, $source);
                    abort_unless($automaticRun->status === 'processing' && $automaticRun->request_id === $requestId
                        && (int) $automaticRun->draft_id === (int) $draftId && $source
                        && AutomaticConversationReply::allowsRun($automaticRun, $company, $conversation, $user, $source)
                        && ($handoff ? ($draftId === null && $body === AutomaticConversationReply::HANDOFF_ACKNOWLEDGEMENT) : $draftId !== null),
                        409, 'El modo o la conversación cambió antes de enviar la respuesta automática.');
                }
                if ($automaticRun === null) {
                    $latestIncomingId = (int) $conversation->messages()->where('direction', 'in')->max('id');
                    $automaticPending = $conversation->messages()->where('direction', 'out')->whereIn('author_type', ['ai_automatic', 'system'])
                        ->whereIn('delivery_status', ['sending', 'unknown'])->where('id', '>', $latestIncomingId)->exists();
                    abort_if($automaticPending, 409, 'Hay una respuesta automática con envío pendiente de confirmar. Revisa su estado antes de enviar otra respuesta.');
                }
                $status = $this->status($conversation);
                if (! $status['ready']) {
                    throw ValidationException::withMessages(['body' => $status['reason']]);
                }
                $interactive = null;
                $attachment = null;
                if ($draftId !== null) {
                    abort_if($conversation->agentCampaign()?->status === 'ended', 409, 'La campaña terminó. Este borrador de IA ya no se puede enviar.');
                    $draft = AiReplyDraft::whereKey($draftId)->lockForUpdate()->first();
                    if (! $draft || (int) $draft->conversation_id !== (int) $conversation->id || (int) $draft->user_id !== (int) $user->id || $draft->used_at !== null) {
                        throw ValidationException::withMessages(['draft_id' => 'Este borrador no está disponible para esta conversación.']);
                    }
                    if ($automaticRun !== null) {
                        abort_unless((int) $draft->source_message_id === (int) $automaticRun->source_message_id && $draft->body === $body,
                            409, 'La respuesta automática ya no corresponde al mensaje recibido.');
                    }
                    if ($draft->agent_snapshot !== null) {
                        $snapshot = $draft->agent_snapshot;
                        abort_unless((int) ($snapshot['campaign_id'] ?? 0) === (int) $conversation->campaign_id
                            && ($snapshot['settings'] ?? null) === $conversation->agentSettings()
                            && (int) ($snapshot['revision'] ?? -1) === (int) $conversation->ai_revision
                            && (int) $draft->source_message_id === (int) $conversation->messages()->where('direction', 'in')->max('id'),
                            409, 'El agente o la conversación cambió. Genera un borrador nuevo.');
                    }
                    if ($draft->interactive !== null) {
                        $id = $draft->interactive['question_id'] ?? null;
                        $question = ConversationQuestions::active($conversation->agentSettings())[$id] ?? null;
                        abort_unless($question && $draft->interactive === ConversationQuestions::payload($question)
                            && $body === $question['body'] && ($questionId === null || $questionId === $id),
                            409, 'La pregunta del borrador cambió. Vuelve a seleccionarla o genera otra sugerencia.');
                        $interactive = $draft->interactive;
                    } elseif ($questionId !== null) {
                        throw ValidationException::withMessages(['question_id' => 'Este borrador no contiene una pregunta con opciones.']);
                    }
                    if ($draft->attachment !== null) {
                        abort_unless($draft->agent_snapshot !== null && $interactive === null && $questionId === null
                            && $conversation->aiMode() === ($automaticRun ? 'automatic' : 'supervised')
                            && $conversation->agentCampaign()?->status === 'active'
                            && ! $conversation->pendingHumanRequest()->exists(),
                            409, 'El agente o la conversación cambió antes de enviar el archivo. Genera otra sugerencia.');
                        if (mb_strlen($body) > 1024) {
                            throw ValidationException::withMessages(['body' => 'El texto que acompaña al archivo admite hasta 1024 caracteres.']);
                        }
                        $attachment = $draft->attachment;
                        $resource = ConversationResources::resolve($conversation, $attachment);
                        $source = $conversation->messages()->whereKey($draft->source_message_id)->where('direction', 'in')->first();
                        $latest = $conversation->messages()->where('direction', 'in')->reorder()->orderByDesc('sent_at')->orderByDesc('id')->value('id');
                        abort_unless($source && (int) $latest === (int) $source->id, 409, 'Llegó otro mensaje. Genera una sugerencia nueva.');
                        $choice = $draft->model === 'configured-resource' ? QuestionResourceReply::resolve($conversation, $source) : null;
                        if ($draft->model === 'configured-resource') {
                            abort_unless($choice && $choice['attachment'] === $attachment, 409, 'La selección del archivo cambió. Genera otro borrador.');
                        }
                        $attachmentContext = [
                            'source_id' => $source->id,
                            'last_outgoing_id' => (int) $conversation->messages()->where('direction', 'out')->max('id'),
                        ];
                    }
                    $draft->update(['used_at' => now()]);
                }
                if ($draftId === null && $questionId !== null) {
                    abort_if($automaticRun !== null, 409, 'El envío automático requiere una pregunta validada.');
                    $question = ConversationQuestions::active($conversation->agentSettings())[$questionId] ?? null;
                    if (! $question || $body !== $question['body']) {
                        throw ValidationException::withMessages(['question_id' => 'Selecciona una pregunta vigente de esta campaña y conserva su texto.']);
                    }
                    $interactive = ConversationQuestions::payload($question);
                }
                if ($interactive !== null) {
                    QuestionResourceReply::validateOffer($conversation, $interactive);
                }
                if ($automaticRun !== null && $interactive !== null) {
                    abort_unless(isset(ConversationQuestions::eligible($conversation)[$interactive['question_id']]),
                        409, 'Esta pregunta ya se mostró o no está habilitada para el envío automático.');
                }
                $last = $conversation->messages()->where('direction', 'in')->reorder()->orderByDesc('sent_at')->orderByDesc('id')->first();
                $message = $conversation->messages()->create([
                    // Options belong to the campaign whose agent approved them, even after a new ad referral.
                    'campaign_id' => $interactive !== null || $attachment !== null ? $conversation->campaign_id : ($last?->campaign_id ?? $conversation->campaign_id),
                    'request_id' => $requestId, 'direction' => 'out', 'type' => $attachment !== null ? ($attachment['mime_type'] === 'application/pdf' ? 'document' : 'image') : ($interactive === null ? 'text' : 'interactive'), 'body' => $body,
                    'author_type' => $handoff ? 'system' : ($automaticRun !== null ? 'ai_automatic' : ($draftId === null ? 'human' : 'ai_assisted')), 'user_id' => $user->id,
                    'delivery_status' => 'sending', 'metadata' => ['interactive' => $interactive, 'attachment' => $attachment, 'requested_question_id' => $questionId, 'resource_reply_source_message_id' => isset($draft) && $draft->model === 'configured-resource' ? $draft->source_message_id : null, 'draft_id' => $draftId, 'automatic_run_id' => $automaticRun?->id, 'handoff_source_message_id' => $handoff ? $source->id : null, 'recipient_id' => (string) $conversation->wa_id, 'phone_number_id' => (string) $conversation->phone_number_id], 'attribution' => 'conversation',
                ]);
                if ($handoff) {
                    $metadata = $source->metadata;
                    $metadata['handoff']['acknowledgement_message_id'] = $message->id;
                    $source->update(['metadata' => $metadata]);
                }
                if ($automaticRun !== null) {
                    $automaticRun->update(['status' => 'sending', 'message_id' => $message->id]);
                } else {
                    // A human send invalidates automatic drafts being prepared for the same context.
                    $conversation->increment('ai_revision');
                }
                if ($attachmentContext !== null) {
                    $attachmentContext['state'] = $this->attachmentState($conversation, $user, $source);
                    $attachmentContext['run'] = $automaticRun?->getAttributes();
                }
                $created = true;

                return $message;
            });
        } catch (QueryException $exception) {
            // The global unique index also guards concurrent requests from different companies.
            $existing = Message::where('request_id', $requestId)->first();
            if (! $existing) {
                throw $exception;
            }
            $created = false;
            $message = $this->existing($existing, $user, $conversation, $body, $draftId, $questionId);
        }
        if (! $created) {
            return $message;
        }

        if ($resource !== null) {
            $upload = $this->uploadResource($message, $resource);
            if ($upload['failure'] !== null) {
                // Uploading media alone never sends a message to the contact.
                return $this->finish($message, 'failed', $upload['failure']);
            }
            try {
                $message = $this->validateUploadedResource($message, $attachmentContext, $upload['id']);
            } catch (Throwable) {
                return $this->finish($message, 'failed', 'attachment_context_changed');
            }
        }

        // Reservation is committed before the request. Never retry a possibly accepted send.
        try {
            $response = Http::withToken((string) config('whatsapp.access_token'))->acceptJson()->asJson()
                ->connectTimeout(10)->timeout($resource !== null ? 20 : 30)->withoutRedirecting()
                ->post('https://graph.facebook.com/'.config('whatsapp.api_version').'/'.data_get($message->metadata, 'phone_number_id').'/messages', $this->providerPayload($message));
        } catch (Throwable) {
            return $this->finish($message, 'unknown', 'transport_unknown');
        }
        $providerId = $response->json('messages.0.id');
        if ($response->successful() && is_string($providerId) && $providerId !== '' && strlen($providerId) <= 255) {
            return $this->finish($message, 'sent', null, $providerId);
        }
        $ambiguous = ! $response->clientError() || $response->status() === 408;
        $code = $response->json('error.code');
        $safeCode = is_int($code) || (is_string($code) && preg_match('/^[0-9]{1,12}$/', $code)) ? 'meta_'.$code : 'http_'.$response->status();

        return $this->finish($message, $ambiguous ? 'unknown' : 'failed', $safeCode);
    }

    private function existing(Message $message, User $user, Conversation $conversation, string $body, ?int $draftId, ?string $questionId): Message
    {
        abort_unless((int) $message->conversation_id === (int) $conversation->id && (int) $message->user_id === (int) $user->id && $message->body === $body && data_get($message->metadata, 'draft_id') === $draftId && data_get($message->metadata, 'requested_question_id') === $questionId, 409, 'La referencia de envío ya se utilizó para otra respuesta.');

        return $message;
    }

    private function uploadResource(Message $message, CampaignResource $resource): array
    {
        try {
            // Freeze the approved bytes before networking, even if the disk changes during upload.
            $contents = Storage::disk('local')->get($resource->path);
            if (! is_string($contents) || strlen($contents) !== (int) $resource->size
                || ! hash_equals((string) $resource->checksum, hash('sha256', $contents))) {
                return ['id' => null, 'failure' => 'attachment_unavailable'];
            }
            $response = Http::withToken((string) config('whatsapp.access_token'))->acceptJson()
                ->connectTimeout(5)->timeout(15)->withoutRedirecting()
                ->attach('file', $contents, $resource->original_name, ['Content-Type' => $resource->mime_type])
                ->post('https://graph.facebook.com/'.config('whatsapp.api_version').'/'.data_get($message->metadata, 'phone_number_id').'/media', [
                    'messaging_product' => 'whatsapp', 'type' => $resource->mime_type,
                ]);
            $id = $response->json('id');
            if ($response->successful() && is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,255}$/D', $id)) {
                return ['id' => $id, 'failure' => null];
            }
            $code = $response->json('error.code');
            $safeCode = is_int($code) || (is_string($code) && preg_match('/^[0-9]{1,12}$/D', $code)) ? 'meta_'.$code : 'http_'.$response->status();
            return ['id' => null, 'failure' => 'media_upload_'.$safeCode];
        } catch (Throwable) {
            return ['id' => null, 'failure' => 'media_upload_transport'];
        }
    }

    private function attachmentState(Conversation $conversation, User $user, Message $source): array
    {
        return [
            'conversation' => array_intersect_key($conversation->getAttributes(), array_flip([
                'company_id', 'campaign_id', 'wa_id', 'phone_number_id', 'channel', 'assigned_to',
                'ai_mode', 'ai_paused', 'ai_activated_by', 'ai_revision', 'ai_after_message_id', 'ai_mode_changed_at', 'marketing_opted_out_at',
            ])),
            'company_status' => $conversation->company?->status,
            'campaign_status' => $conversation->agentCampaign()?->status,
            'settings_hash' => AutomaticConversationReply::settingsHash($conversation->company, $conversation),
            'user' => array_intersect_key($user->getAttributes(), array_flip(['id', 'role', 'active'])),
            'source' => array_intersect_key($source->getAttributes(), array_flip(['id', 'conversation_id', 'direction', 'provider_id', 'body', 'sent_at', 'metadata'])),
            'pending_handoff' => $conversation->pendingHumanRequest()->value('id'),
        ];
    }

    private function validateUploadedResource(Message $reserved, array $context, string $mediaId): Message
    {
        return DB::transaction(function () use ($reserved, $context, $mediaId) {
            $company = Company::whereKey($context['state']['conversation']['company_id'])->lockForUpdate()->firstOrFail();
            $conversation = Conversation::whereKey($reserved->conversation_id)->lockForUpdate()->firstOrFail();
            $conversation->setRelation('company', $company);
            $conversation->setRelation('campaign', $conversation->campaign_id ? Campaign::whereKey($conversation->campaign_id)->where('company_id', $company->id)->lockForUpdate()->first() : null);
            $user = User::whereKey($reserved->user_id)->lockForUpdate()->firstOrFail();
            $source = Message::whereKey($context['source_id'])->lockForUpdate()->firstOrFail();
            $message = Message::whereKey($reserved->id)->lockForUpdate()->firstOrFail();
            ConversationAccess::authorize($user, $conversation);
            abort_unless($message->delivery_status === 'sending'
                && $this->attachmentState($conversation, $user, $source) === $context['state']
                && $this->status($conversation)['ready'], 409);
            $latest = $conversation->messages()->where('direction', 'in')->reorder()->orderByDesc('sent_at')->orderByDesc('id')->value('id');
            abort_unless((int) $latest === (int) $source->id
                && (int) $conversation->messages()->where('direction', 'in')->max('id') === (int) $source->id
                && ! $conversation->messages()->where('direction', 'out')->where('id', '>', $context['last_outgoing_id'])->whereKeyNot($message->id)->exists(), 409);
            $draft = AiReplyDraft::whereKey(data_get($message->metadata, 'draft_id'))->lockForUpdate()->firstOrFail();
            $attachment = data_get($message->metadata, 'attachment');
            abort_unless($draft->used_at !== null && $draft->attachment === $attachment
                && (int) $draft->conversation_id === (int) $conversation->id
                && (int) $draft->user_id === (int) $user->id && (int) $draft->source_message_id === (int) $source->id, 409);
            ConversationResources::resolve($conversation, $attachment);
            if ($draft->model === 'configured-resource') {
                $choice = QuestionResourceReply::resolve($conversation, $source, $message->id);
                abort_unless($choice && $choice['attachment'] === $attachment, 409);
            }
            if ($context['run'] !== null) {
                $run = AutomaticReplyRun::whereKey($context['run']['id'])->lockForUpdate()->firstOrFail();
                abort_unless($run->getAttributes() === $context['run'] && $run->status === 'sending'
                    && (int) $run->message_id === (int) $message->id, 409);
            }
            $metadata = $message->metadata;
            $metadata['media_id'] = $mediaId;
            $message->update(['metadata' => $metadata]);
            return $message;
        });
    }

    private function providerPayload(Message $message): array
    {
        $payload = [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual',
            'to' => data_get($message->metadata, 'recipient_id'), 'type' => $message->type,
            'biz_opaque_callback_data' => $message->request_id,
        ];
        $interactive = data_get($message->metadata, 'interactive');
        if ($message->type === 'interactive' && is_array($interactive)) {
            $payload['interactive'] = [
                'type' => 'button', 'body' => ['text' => $message->body],
                'action' => ['buttons' => array_map(fn ($button) => [
                    'type' => 'reply', 'reply' => ['id' => 'fmq:'.$message->id.':'.$button['id'], 'title' => $button['title']],
                ], $interactive['buttons'])],
            ];
        } elseif (in_array($message->type, ['image', 'document'], true) && is_array(data_get($message->metadata, 'attachment'))) {
            $payload[$message->type] = ['id' => data_get($message->metadata, 'media_id'), 'caption' => $message->body];
            if ($message->type === 'document') {
                $payload['document']['filename'] = data_get($message->metadata, 'attachment.original_name');
            }
        } else {
            $payload['type'] = 'text';
            $payload['text'] = ['preview_url' => false, 'body' => $message->body];
        }
        return $payload;
    }

    private function finish(Message $message, string $status, ?string $failureCode, ?string $providerId = null): Message
    {
        return DB::transaction(function () use ($message, $status, $failureCode, $providerId) {
            $conversation = Conversation::whereKey($message->conversation_id)->lockForUpdate()->firstOrFail();
            $message = Message::whereKey($message->id)->lockForUpdate()->firstOrFail();
            if ($providerId !== null && $message->provider_id !== null && $message->provider_id !== $providerId) {
                $status = 'unknown';
                $failureCode = 'provider_id_conflict';
                $providerId = null;
            }
            if ($providerId !== null && Message::where('provider_id', $providerId)->whereKeyNot($message->id)->exists()) {
                $status = 'unknown';
                $failureCode = 'provider_id_conflict';
                $providerId = null;
            }
            // An authenticated callback may already have settled this reservation.
            if ($message->delivery_status === 'sending') {
                $message->delivery_status = $status;
                $message->failure_code = $failureCode;
            }
            if ($providerId !== null) {
                $message->provider_id = $providerId;
            }
            $message->save();
            if (in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
                self::recordAccepted($message, $conversation);
            }

            return $message->fresh();
        });
    }

    public static function recordAccepted(Message $message, Conversation $conversation): void
    {
        if (! in_array($message->delivery_status, ['sent', 'delivered', 'read'], true)) {
            return;
        }
        $metadata = $message->metadata ?? [];
        if (! empty($metadata['accepted_recorded'])) {
            return;
        }
        $metadata['accepted_recorded'] = true;
        // A late delivery callback must not move an older send ahead of newer messages.
        $message->update(['sent_at' => $message->sent_at ?? $message->created_at, 'metadata' => $metadata]);
        if (! $conversation->last_message_at || $message->sent_at->gte($conversation->last_message_at)) {
            $conversation->update(['last_message' => $message->body, 'last_message_at' => $message->sent_at]);
        }
        Activity::create(['company_id' => $conversation->company_id, 'campaign_id' => $message->campaign_id, 'user_id' => $message->user_id, 'type' => 'whatsapp_reply', 'description' => 'Respuesta enviada por WhatsApp.', 'metadata' => ['message_id' => $message->id, 'author_type' => $message->author_type]]);
    }
}

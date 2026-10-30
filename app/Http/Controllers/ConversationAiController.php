<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\CampaignResource;
use App\Models\Company;
use App\Models\Conversation;
use App\Services\ConversationAssistant;
use App\Services\AutomaticConversationReply;
use App\Services\WhatsAppReceiver;
use App\Support\ConversationAccess;
use App\Support\ConversationQuestions;
use App\Support\ConversationResources;
use App\Support\InstructionTextFormat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConversationAiController extends Controller
{
    public function updateCompany(Request $request, Company $company)
    {
        abort_unless($request->user()->canManage(), 403);
        return response()->json(['message' => 'Selecciona una campaña para configurar su agente.'], 409);
    }

    public function update(Request $request, Campaign $campaign, WhatsAppReceiver $receiver)
    {
        abort_unless($request->user()->canManage(), 403);
        if (is_string($request->input('instructions'))) {
            // Multipart forms encode textarea newlines as CRLF, unlike the accompanying JSON.
            $request->merge(['instructions' => InstructionTextFormat::normalizeNewlines($request->input('instructions'))]);
        }
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'name' => ['required', 'string', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:4000'],
            'instructions_format' => ['sometimes', 'required', 'string', 'max:100000'],
            'knowledge' => ['nullable', 'string', 'max:12000'],
            'questions_json' => ['sometimes', 'required', 'string', 'max:100000'],
            'mode' => ['sometimes', Rule::in(['supervised'])],
            'attention_mode' => ['sometimes', Rule::in(['per_conversation', 'automatic', 'supervised', 'off'])],
        ]);
        $format = array_key_exists('instructions_format', $data)
            ? InstructionTextFormat::decode($data['instructions_format'], $data['instructions'] ?? '') : null;
        $questions = array_key_exists('questions_json', $data) ? ConversationQuestions::decode($data['questions_json']) : null;
        $result = DB::transaction(function () use ($request, $campaign, $data, $receiver, $format, $questions) {
            $company = Company::query()->lockForUpdate()->findOrFail($campaign->company_id);
            $current = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            abort_unless((int) $current->company_id === (int) $company->id, 409);
            $user = $request->user()->fresh();
            abort_unless($user?->canManage(), 403);
            $before = $current->ai_settings ?? [];
            $attentionMode = $data['attention_mode'] ?? $current->aiAttentionMode();
            $enabled = (bool) $data['enabled'];
            if ($enabled && $current->status === 'ended') {
                throw ValidationException::withMessages(['enabled' => 'La campaña terminó. Su agente permanece desactivado.']);
            }
            $modeChanged = $attentionMode !== $current->aiAttentionMode();
            $applyMode = $modeChanged || ($enabled && ! ($before['enabled'] ?? false));
            if ($enabled && $attentionMode === 'automatic') {
                $this->validateAutomaticCompany($company, $receiver, 'attention_mode');
                if ($current->status !== 'active') {
                    throw ValidationException::withMessages(['attention_mode' => 'Activa la campaña antes de habilitar respuestas automáticas.']);
                }
            }
            $settings = [
                'enabled' => $enabled,
                'mode' => 'supervised',
                'name' => $data['name'],
                'instructions' => $data['instructions'] ?? '',
                'knowledge' => $data['knowledge'] ?? '',
                'questions' => $questions ?? ($before['questions'] ?? []),
            ];
            $this->validateQuestionResources($current, $settings['questions']);
            if ($format !== null) {
                $settings['instructions_format'] = $format;
            } elseif ($settings['instructions'] === InstructionTextFormat::normalizeNewlines((string) ($before['instructions'] ?? '')) && array_key_exists('instructions_format', $before)) {
                // Older open forms may save other settings without knowing about visual formatting.
                try {
                    $settings['instructions_format'] = InstructionTextFormat::normalize($before['instructions_format'], $settings['instructions']);
                } catch (ValidationException) {
                    // Discard invalid legacy presentation data while preserving the instructions themselves.
                }
            }
            // Old open forms preserve the attention policy instead of silently resetting it.
            if (array_key_exists('attention_mode', $data) || array_key_exists('attention_mode', $before)) {
                $settings['attention_mode'] = $attentionMode;
                $settings['attention_activated_by'] = $enabled && $attentionMode === 'automatic'
                    ? ($applyMode ? $user->id : ($before['attention_activated_by'] ?? $user->id)) : null;
                $settings['attention_mode_changed_at'] = $applyMode ? now()->startOfSecond()->toIso8601String() : ($before['attention_mode_changed_at'] ?? now()->startOfSecond()->toIso8601String());
            }
            $current->update(['ai_settings' => $settings]);
            $conversations = $current->conversations()->where('company_id', $company->id)->lockForUpdate()->get();
            $modes = [];
            foreach ($conversations as $conversation) {
                $changes = ['ai_revision' => $conversation->ai_revision + 1];
                if (! $enabled || ($applyMode && $attentionMode !== 'per_conversation')) {
                    $mode = $enabled ? $attentionMode : 'off';
                    if ($conversation->marketing_opted_out_at || $conversation->assigned_to || $conversation->ai_mode === 'off') {
                        $mode = 'off';
                    } elseif ($mode === 'automatic' && $conversation->pendingHumanRequest()->exists()) {
                        $mode = 'supervised';
                    }
                    if ($mode === 'automatic' && ! $this->supportsAutomatic($conversation)) {
                        $mode = 'off';
                    }
                    $changes += [
                        'ai_mode' => $mode, 'ai_paused' => $mode === 'off',
                        'ai_activated_by' => $mode === 'automatic' ? $user->id : null,
                        'ai_after_message_id' => (int) $conversation->messages()->where('direction', 'in')->max('id'),
                        'ai_mode_changed_at' => now()->startOfSecond(),
                    ];
                }
                $conversation->update($changes);
                $conversation->setRelation('company', $company);
                $conversation->setRelation('campaign', $current);
                $modes[$conversation->id] = ['mode' => $conversation->aiMode(), 'paused' => (bool) $conversation->ai_paused];
            }

            return ['campaign_id' => $current->id, 'questions' => $settings['questions'], 'attention_mode' => $attentionMode, 'enabled' => $enabled, 'conversation_modes' => (object) $modes];
        });

        return response()->json($result + ['message' => 'Configuración del agente guardada.']);
    }

    private function validateQuestionResources(Campaign $campaign, array $questions): void
    {
        foreach ($questions as $index => $question) {
            foreach ($question['buttons'] ?? [] as $buttonIndex => $button) {
                if (($button['action'] ?? null) !== 'send_resource') {
                    continue;
                }
                $resource = CampaignResource::withTrashed()->where('campaign_id', $campaign->id)
                    ->whereKey($button['resource_id'] ?? 0)->lockForUpdate()->first();
                $field = "questions.$index.buttons.$buttonIndex.resource_id";
                if (! $resource) {
                    throw ValidationException::withMessages([$field => 'Selecciona un recurso de esta campaña.']);
                }
                // Disabled questions keep their references so an archived resource can be repaired later.
                if (! ($question['enabled'] ?? false)) {
                    continue;
                }
                if ($resource->trashed() || ! $resource->enabled || ! $resource->auto_send
                    || trim((string) $resource->send_condition) === '' || ConversationResources::deliveryProblem($resource) !== null) {
                    throw ValidationException::withMessages([$field => 'El recurso no está disponible para enviar. Actívalo y autoriza su envío, selecciona otro archivo o desactiva esta pregunta.']);
                }
            }
        }
    }

    private function validateAutomaticCompany(Company $company, WhatsAppReceiver $receiver, string $field): void
    {
        if (! AutomaticConversationReply::queueReady()) {
            throw ValidationException::withMessages([$field => 'La cola de respuestas automáticas necesita configuración del servidor.']);
        }
        if (! filled(config('ai.api_key')) || ! filled(config('whatsapp.access_token'))) {
            throw ValidationException::withMessages([$field => 'Configura las conexiones de IA y WhatsApp antes de activar el modo automático.']);
        }
        if ($company->status !== 'active' || (int) $receiver->company()?->id !== (int) $company->id
            || ! preg_match('/^[0-9]{1,30}$/', (string) config('whatsapp.phone_number_id'))
            || ! preg_match('/^v[0-9]{1,3}\\.0$/', (string) config('whatsapp.api_version'))) {
            throw ValidationException::withMessages([$field => 'Esta empresa no corresponde a la cuenta activa de WhatsApp configurada.']);
        }
    }

    private function supportsAutomatic(Conversation $conversation): bool
    {
        return $conversation->channel === 'whatsapp'
            && (string) $conversation->phone_number_id === (string) config('whatsapp.phone_number_id')
            && preg_match('/^[0-9]{5,20}$/', (string) $conversation->wa_id);
    }

    public function draft(Request $request, Conversation $conversation, ConversationAssistant $assistant)
    {
        ConversationAccess::authorize($request->user(), $conversation);
        $draft = $assistant->generate($conversation, $request->user());

        $attachment = ConversationResources::presentation($draft->attachment);

        return response()->json(['draft_id' => $draft->id, 'body' => $draft->body, 'interactive' => $draft->interactive, 'question_id' => $draft->interactive['question_id'] ?? null,
            'attachment' => $attachment === null ? null : \Illuminate\Support\Arr::only($attachment, ['resource_id', 'name', 'original_name', 'mime_type', 'size']),
        ], 201);
    }

    public function control(Request $request, Conversation $conversation, WhatsAppReceiver $receiver)
    {
        ConversationAccess::authorize($request->user(), $conversation);
        $data = $request->validate([
            'mode' => ['required_without:action', 'prohibits:action', Rule::in(['automatic', 'supervised', 'off'])],
            'action' => ['required_without:mode', 'prohibits:mode', Rule::in(['pause', 'resume', 'take'])],
        ]);
        $action = $data['action'] ?? null;
        $mode = $data['mode'] ?? ($action === 'resume' ? 'supervised' : 'off');
        $current = DB::transaction(function () use ($request, $conversation, $mode, $action, $receiver) {
            $company = Company::query()->lockForUpdate()->findOrFail($conversation->company_id);
            $campaign = $conversation->campaign_id ? Campaign::whereKey($conversation->campaign_id)->where('company_id', $company->id)->lockForUpdate()->first() : null;
            $current = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            abort_unless($current->company_id === $company->id, 409);
            $current->setRelation('company', $company);
            abort_unless((int) $current->campaign_id === (int) $conversation->campaign_id, 409);
            $current->setRelation('campaign', $campaign);
            $currentUser = $request->user()->fresh();
            abort_unless($currentUser, 403);
            ConversationAccess::authorize($currentUser, $current);
            if ($mode !== 'off' && $campaign?->status === 'ended') {
                throw ValidationException::withMessages(['mode' => 'La campaña terminó. Puedes continuar la atención manualmente.']);
            }
            if ($current->agentAttentionMode() !== 'per_conversation' && ! in_array($action, ['take', 'pause'], true)) {
                throw ValidationException::withMessages(['mode' => 'El modo está definido para la campaña. Elige Por conversación en Configurar agente para cambiarlo individualmente.']);
            }
            if ($mode !== 'off' && ! ($current->agentSettings()['enabled'] ?? false)) {
                throw ValidationException::withMessages(['mode' => 'Selecciona una campaña y habilita su agente en Configurar agente.']);
            }
            if ($mode !== 'off' && $current->marketing_opted_out_at) {
                throw ValidationException::withMessages(['mode' => 'El contacto pidió detener el seguimiento. La IA permanece desactivada.']);
            }
            if ($mode === 'automatic') {
                if ($campaign?->status !== 'active') {
                    throw ValidationException::withMessages(['mode' => 'Activa la campaña antes de habilitar respuestas automáticas.']);
                }
                if (! AutomaticConversationReply::queueReady()) {
                    throw ValidationException::withMessages(['mode' => 'La cola de respuestas automáticas necesita configuración del servidor.']);
                }
                if (! filled(config('ai.api_key')) || ! filled(config('whatsapp.access_token'))) {
                    throw ValidationException::withMessages(['mode' => 'Configura las conexiones de IA y WhatsApp antes de activar el modo automático.']);
                }
                if ((int) $receiver->company()?->id !== (int) $company->id || $current->channel !== 'whatsapp'
                    || (string) $current->phone_number_id !== (string) config('whatsapp.phone_number_id')
                    || ! preg_match('/^[0-9]{5,20}$/', (string) $current->wa_id)
                    || ! preg_match('/^[0-9]{1,30}$/', (string) config('whatsapp.phone_number_id'))
                    || ! preg_match('/^v[0-9]{1,3}\\.0$/', (string) config('whatsapp.api_version'))) {
                    throw ValidationException::withMessages(['mode' => 'Esta conversación no corresponde a la cuenta de WhatsApp configurada.']);
                }
            }
            $changes = [
                'ai_mode' => $mode, 'ai_paused' => $mode === 'off',
                'ai_revision' => $current->ai_revision + 1,
                'ai_activated_by' => $mode === 'automatic' ? $currentUser->id : null,
                'ai_after_message_id' => (int) $current->messages()->where('direction', 'in')->max('id'),
                'ai_mode_changed_at' => now(),
            ];
            if ($action === 'take') {
                $changes['assigned_to'] = $currentUser->id;
                foreach ($current->messages()->where('direction', 'in')->where('metadata->handoff->status', 'pending')->lockForUpdate()->get() as $message) {
                    $metadata = $message->metadata ?? [];
                    $metadata['handoff'] = array_replace($metadata['handoff'], [
                        'status' => 'taken', 'resolved_at' => now()->toIso8601String(), 'resolved_by' => $currentUser->id,
                    ]);
                    $message->update(['metadata' => $metadata]);
                }
            }
            $current->update($changes);

            return $current;
        });

        return response()->json([
            'mode' => $current->aiMode(), 'paused' => (bool) $current->ai_paused,
            'assigned_to' => $current->assigned_to,
            'message' => $action === 'take' ? 'La conversación quedó asignada a ti y la IA está desactivada.' : match ($mode) {
                'automatic' => 'Modo automático activado para los mensajes nuevos de esta conversación.',
                'supervised' => 'Modo supervisado: revisa cada sugerencia antes de enviarla.',
                'off' => 'IA desactivada en esta conversación. Puedes responder manualmente.',
            },
        ]);
    }
}

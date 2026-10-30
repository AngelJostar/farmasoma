<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\Message;

/** Resolves an explicit button choice without asking a model to choose the file. */
class QuestionResourceReply
{
    public static function requested(Message $source): bool
    {
        return data_get($source->metadata, 'question_reply.action') === 'send_resource';
    }

    public static function resolve(Conversation $conversation, Message $source, ?int $reservedMessageId = null): ?array
    {
        if (! self::requested($source)) {
            return null;
        }
        $reason = 'La opción o su archivo ya no está disponible. Revisa la pregunta y el recurso de esta campaña.';
        $reply = data_get($source->metadata, 'question_reply');
        abort_unless((int) $source->conversation_id === (int) $conversation->id
            && (int) $source->campaign_id === (int) $conversation->campaign_id
            && $source->direction === 'in' && $source->sent_at
            && $source->sent_at->lte(now()) && $source->sent_at->gt(now()->subHours(24))
            && ! $conversation->marketing_opted_out_at && ! $conversation->ai_paused
            && ! $conversation->pendingHumanRequest()->exists()
            && $conversation->agentCampaign()?->status === 'active', 409, $reason);

        $outgoing = $conversation->messages()->whereKey($reply['outgoing_message_id'] ?? 0)
            ->where('direction', 'out')->where('type', 'interactive')
            ->where('campaign_id', $conversation->campaign_id)
            ->whereIn('delivery_status', ['sent', 'delivered', 'read'])->first();
        $offered = data_get($outgoing?->metadata, 'interactive');
        $question = ConversationQuestions::active($conversation->agentSettings())[$reply['question_id'] ?? ''] ?? null;
        $button = collect($question['buttons'] ?? [])->firstWhere('id', $reply['button_id'] ?? '');
        $savedButton = collect($offered['buttons'] ?? [])->firstWhere('id', $reply['button_id'] ?? '');
        abort_unless($outgoing && $outgoing->provider_id && $outgoing->sent_at
            && $source->sent_at->gte($outgoing->sent_at)
            && ($offered['question_id'] ?? null) === ($reply['question_id'] ?? null)
            && $button && $button === $savedButton && $button['action'] === 'send_resource'
            && ($reply['resource_id'] ?? null) === $button['resource_id']
            && ($reply['caption'] ?? null) === $button['caption']
            && data_get($source->metadata, 'reply_id') === 'fmq:'.$outgoing->id.':'.$button['id'], 409, $reason);

        // An identical webhook/second draft cannot send the same response twice.
        $prior = $conversation->messages()->where('direction', 'out')
            ->where('metadata->resource_reply_source_message_id', $source->id)
            ->whereIn('delivery_status', ['sending', 'unknown', 'sent', 'delivered', 'read']);
        if ($reservedMessageId !== null) {
            $prior->whereKeyNot($reservedMessageId);
        }
        abort_if($prior->exists(), 409, 'Este archivo ya se envió o su envío está pendiente de confirmar para esa selección.');

        $resource = ConversationResources::eligible($conversation)[$button['resource_id']] ?? null;
        abort_unless($resource, 409, $reason);
        return ['body' => $button['caption'], 'attachment' => $resource];
    }

    public static function validateOffer(Conversation $conversation, array $interactive): void
    {
        $buttons = array_filter($interactive['buttons'], fn ($button) => $button['action'] === 'send_resource');
        if (! $buttons) {
            return;
        }
        abort_unless($conversation->agentCampaign()?->status === 'active', 409,
            'La campaña no está activa. No puedes ofrecer botones de envío de archivos; puedes continuar la atención manualmente.');
        $resources = ConversationResources::eligible($conversation);
        foreach ($buttons as $button) {
            abort_unless(isset($resources[$button['resource_id']]), 409,
                'Una opción utiliza un archivo no disponible. Revisa los recursos de la campaña antes de enviar la pregunta.');
        }
    }
}

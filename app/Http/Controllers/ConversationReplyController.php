<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Services\WhatsAppSender;
use App\Support\ConversationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationReplyController extends Controller
{
    public function store(Request $request, Conversation $conversation, WhatsAppSender $sender): JsonResponse
    {
        ConversationAccess::authorize($request->user(), $conversation);
        if (is_string($request->input('body'))) {
            $request->merge(['body' => trim(str_replace(["\r\n", "\r"], "\n", $request->input('body')))]);
        }
        $data = $request->validate(['body' => ['required', 'string', 'max:4096'], 'request_id' => ['required', 'uuid'], 'draft_id' => ['nullable', 'integer', 'min:1'], 'question_id' => ['nullable', 'string', 'regex:/^[a-zA-Z0-9_-]{1,50}$/']]);
        $message = $sender->send($request->user(), $conversation, $data['body'], strtolower($data['request_id']), isset($data['draft_id']) ? (int) $data['draft_id'] : null, null, $data['question_id'] ?? null);
        [$code, $description] = match ($message->delivery_status) {
            'failed' => [422, 'WhatsApp rechazó el envío. Revisa la configuración antes de intentar una nueva respuesta.'],
            'unknown' => [503, 'No se pudo confirmar el envío. Actualiza la conversación para consultar su estado antes de volver a enviar.'],
            'sending' => [202, 'El envío está en proceso. Actualiza la conversación para consultar su estado.'],
            default => [200, 'Respuesta aceptada por WhatsApp.'],
        };

        return response()->json(['message_id' => $message->id, 'delivery_status' => $message->delivery_status, 'message' => $description], $code);
    }
}

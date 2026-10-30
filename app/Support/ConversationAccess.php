<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\User;

class ConversationAccess
{
    public static function canReply(User $user, Conversation $conversation): bool
    {
        return $user->canEditLeads()
            && $conversation->company?->status === 'active'
            && ($user->canManage() || ! $conversation->assigned_to || (int) $conversation->assigned_to === $user->id);
    }

    public static function authorize(User $user, Conversation $conversation): void
    {
        abort_unless(self::canReply($user, $conversation), 403, 'No tienes permiso para responder esta conversación.');
    }
}

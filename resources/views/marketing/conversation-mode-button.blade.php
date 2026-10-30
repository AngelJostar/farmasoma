@php
    $conversationMode=$modeConversation->aiMode();
    $modeLabels=['automatic'=>'Automático','supervised'=>'Supervisado','off'=>'IA desactivada'];
    $modeContact=$modeConversation->contact_name?:$modeConversation->lead?->name?:$modeConversation->wa_id;
@endphp
<button class="btn m-conversation-mode" type="button" data-conversation-mode data-conversation-id="{{ $modeConversation->id }}" data-company-id="{{ $modeConversation->company_id }}" data-campaign-id="{{ $modeConversation->campaign_id }}" data-attention-mode="{{ $modeConversation->agentAttentionMode() }}" data-agent-url="{{ route('marketing.conversations.agent',$modeConversation) }}" data-agent-mode="{{ $conversationMode }}" data-agent-saved-mode="{{ $modeConversation->ai_paused?'off':($modeConversation->ai_mode??'supervised') }}" data-contact-name="{{ $modeContact }}" aria-haspopup="dialog" aria-controls="conversation-mode-dialog" aria-label="Modo de IA de {{ $modeContact }}: {{ $modeLabels[$conversationMode] }}" title="{{ $modeLabels[$conversationMode] }} · Cambiar modo de IA" @disabled(!\App\Support\ConversationAccess::canReply(auth()->user(),$modeConversation))>
    <span data-mode-icon="automatic" @if($conversationMode!=='automatic') hidden @endif><x-icon name="automation" size="14" /></span>
    <span data-mode-icon="supervised" @if($conversationMode!=='supervised') hidden @endif><x-icon name="shield" size="14" /></span>
    <span data-mode-icon="off" @if($conversationMode!=='off') hidden @endif><x-icon name="close" size="14" /></span>
    <span data-mode-label>{{ $modeLabels[$conversationMode] }}</span>
</button>

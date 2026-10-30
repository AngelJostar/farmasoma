@php
    $humanRequest=$handoffConversation->pendingHumanRequest;
    $handoffCanReply=\App\Support\ConversationAccess::canReply(auth()->user(),$handoffConversation);
    $handoffName=$handoffConversation->contact_name?:$handoffConversation->lead?->name?:$handoffConversation->wa_id;
@endphp
@if($humanRequest)
    @if($handoffCanReply)
        <button type="button" class="btn m-human-handoff {{ $compactHandoff?'is-compact':'' }}" data-human-handoff
            data-conversation-id="{{ $handoffConversation->id }}" data-handoff-request-id="{{ $humanRequest->id }}" data-contact-name="{{ $handoffName }}"
            data-conversation-url="{{ route('marketing.conversations',array_merge($scope,['conversation'=>$handoffConversation->id,'q'=>request('q')])) }}"
            aria-label="Atención humana pendiente: {{ $handoffName }}" title="Solicitó hablar con un asesor" aria-haspopup="dialog" aria-controls="conversation-handoff-dialog">
            <x-icon name="user-unassigned" size="16" />@unless($compactHandoff)<span>Atención humana pendiente</span>@endunless
        </button>
    @else
        <span class="m-human-handoff {{ $compactHandoff?'is-compact':'' }}" role="img" aria-label="Atención humana pendiente: {{ $handoffName }}" title="Solicitó hablar con un asesor"><x-icon name="user-unassigned" size="16" />@unless($compactHandoff)<span>Atención humana pendiente</span>@endunless</span>
    @endif
@endif

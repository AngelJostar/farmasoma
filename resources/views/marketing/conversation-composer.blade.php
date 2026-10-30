@php $conversationAgentSettings=$selected->agentSettings(); $conversationQuestions=array_values(\App\Support\ConversationQuestions::active($conversationAgentSettings)); $agentPaused=(bool)($selected->ai_paused??false); $agentMode=$selected->aiMode(); $assignedToCurrentUser=$selected->assigned_to===auth()->id(); @endphp
<form id="conversation-composer" class="m-conversation-composer" method="post" action="{{ route('marketing.conversations.reply',$selected) }}" data-conversation-composer data-user-id="{{ auth()->id() }}" data-conversation-id="{{ $selected->id }}"
    data-draft-url="{{ route('marketing.conversations.ai-draft',$selected) }}" data-agent-url="{{ route('marketing.conversations.agent',$selected) }}"
    data-agent-ready="{{ $agentConnectionReady?'1':'0' }}" data-resource-choice-ready="{{ ($resourceChoiceReady??false)?'1':'0' }}" data-reply-ready="{{ $replyConnectionReady?'1':'0' }}" data-agent-enabled="{{ !empty($conversationAgentSettings['enabled'])?'1':'0' }}"
    data-handoff-request-id="{{ $selected->pendingHumanRequest?->id }}" data-agent-mode="{{ $agentMode }}" data-company-id="{{ $selected->company_id }}" data-campaign-id="{{ $selected->campaign_id }}" data-questions="{{ json_encode($conversationQuestions, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}" data-agent-paused="{{ $agentPaused?'1':'0' }}" data-current-user="{{ auth()->user()->name }}" data-assigned-to-current-user="{{ $assignedToCurrentUser?'1':'0' }}" novalidate>
    @csrf
    <input type="hidden" name="question_id" value=""><input type="hidden" name="draft_id" value=""><input type="hidden" name="request_id" value="">
    <div class="m-composer-top">
        <label for="conversation-reply">Respuesta</label><button class="btn m-add-options" type="button" data-add-options aria-haspopup="dialog" aria-controls="conversation-options"><x-icon name="plus" size="14" />Agregar opciones</button>
        <div class="m-composer-agent-controls">
            @include('marketing.conversation-mode-button',['modeConversation'=>$selected])
            <button class="btn" type="button" data-agent-action="take" @disabled($assignedToCurrentUser&&$agentMode==='off'&&!$selected->pendingHumanRequest)>{{ $selected->pendingHumanRequest?'Tomar conversación':($assignedToCurrentUser?($agentMode==='off'?'Asignada a mí':'Atender manualmente'):'Tomar conversación') }}</button>
        </div>
    </div>
    <textarea id="conversation-reply" class="input m-textarea" name="body" rows="3" maxlength="4096" aria-label="Respuesta para revisar y enviar" placeholder="Escribe una respuesta o pide una sugerencia para revisarla." required></textarea>
    <div class="m-composer-question" data-question-preview hidden><div class="m-question-preview-heading"><span class="muted small">Opciones que recibirá el cliente</span><button class="btn" type="button" data-remove-options>Quitar opciones</button></div><div class="m-question-buttons" data-question-preview-buttons role="group" aria-label="Opciones de la respuesta"></div><small class="muted">El texto pertenece a una pregunta guardada. Quita las opciones para escribir una respuesta libre.</small></div>
    <div class="m-composer-attachment" data-attachment-preview hidden><x-icon name="report" :size="22" /><div><strong data-attachment-name></strong><span class="muted small" data-attachment-details></span><small class="muted" data-attachment-help>Este archivo se enviará junto con el texto al aprobar la respuesta.</small></div><button class="btn" type="button" data-remove-attachment>Quitar archivo</button></div>
    <div class="m-composer-bottom">
        <div class="m-composer-draft-state"><span class="badge purple" data-agent-draft-label hidden>IA · pendiente de revisión</span><output class="muted small" data-reply-count aria-label="Caracteres de la respuesta">0 / 4096</output></div>
        <div class="m-composer-send-controls"><button class="btn" type="button" data-suggest-reply @if($agentMode!=='supervised') hidden @endif><x-icon name="automation" size="16" />Sugerir respuesta</button><button class="btn primary" type="submit">Enviar por WhatsApp</button></div>
    </div>
</form>
@include('marketing.conversation-options-dialog')

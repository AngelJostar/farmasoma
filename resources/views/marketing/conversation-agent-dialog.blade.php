@if($agentCampaign && auth()->user()->canManage())
<dialog class="marketing-create-dialog conversation-agent-dialog" id="conversation-agent-settings" aria-labelledby="conversation-agent-title">
    <div class="m-view">
        <header class="marketing-create-heading"><div><h2 id="conversation-agent-title">Configurar agente</h2><p class="muted">{{ $agentCampaign->name }} · {{ $agentCompany->name }}</p></div><button class="btn" type="button" data-dialog-close aria-label="Cerrar configuración del agente"><x-icon name="close" /></button></header>
        <form method="post" action="{{ route('marketing.campaigns.agent.update',$agentCampaign) }}" data-agent-settings-form data-company-id="{{ $agentCompany->id }}" data-campaign-id="{{ $agentCampaign->id }}" novalidate>
            @csrf @method('patch')
            <input type="hidden" name="mode" value="supervised">
            <div class="m-form-grid">
                <x-field name="name" id-prefix="agent" label="Nombre del agente" :value="$agentSettings['name']??('Asistente de '.$agentCampaign->name)" :use-old="false" required maxlength="100" />
                <div class="m-field"><label for="agent-mode">Modo de atención</label>
                    <select class="input" id="agent-mode" name="attention_mode" aria-describedby="agent-mode-help">
                        @foreach(['per_conversation'=>'Por conversación','automatic'=>'Automático','supervised'=>'Supervisado','off'=>'Desactivado'] as $attentionValue=>$attentionLabel)
                            <option value="{{ $attentionValue }}" @selected($agentCampaign->aiAttentionMode()===$attentionValue)>{{ $attentionLabel }}</option>
                        @endforeach
                    </select>
                    <small class="muted" id="agent-mode-help" data-attention-mode-help>Por conversación conserva los ajustes individuales. Los demás modos se aplican a esta campaña.</small>
                </div>
                <label class="m-check full"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(!empty($agentSettings['enabled']))>Habilitar IA para esta campaña</label>
                <div class="m-field full" data-instructions-field>
                    <label id="agent-instructions-label" for="agent-instructions">Instrucciones de atención</label>
                    <textarea class="input m-textarea" id="agent-instructions" name="instructions" maxlength="4000" placeholder="Tono de atención, límites y situaciones que requieren intervención humana.">{{ $agentSettings['instructions']??'' }}</textarea>
                    <input type="hidden" name="instructions_format" data-instructions-format value="{{ json_encode($agentSettings['instructions_format']??[], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}" disabled>
                    <div class="m-instructions-editor" data-instructions-editor hidden>
                        <div class="m-instructions-toolbar" role="toolbar" aria-label="Formato de instrucciones">
                            <button type="button" class="btn" data-instructions-command="bold" aria-label="Negrita" aria-pressed="false" aria-keyshortcuts="Control+B Meta+B" title="Negrita (Ctrl+B)"><strong aria-hidden="true">B</strong><span>Negrita</span></button>
                            <button type="button" class="btn" data-instructions-command="italic" aria-label="Cursiva" aria-pressed="false" aria-keyshortcuts="Control+I Meta+I" title="Cursiva (Ctrl+I)"><em aria-hidden="true">I</em><span>Cursiva</span></button>
                            <button type="button" class="btn" data-instructions-command="insertUnorderedList" aria-label="Viñetas" aria-pressed="false" title="Agregar o quitar viñetas"><span class="m-instructions-bullet-icon" aria-hidden="true">☷</span><span>Viñetas</span></button>
                            <button type="button" class="btn" data-instructions-command="removeFormat" aria-label="Sin formato" title="Quitar negrita y cursiva de la selección"><span aria-hidden="true">Tx</span><span>Sin formato</span></button>
                        </div>
                        <div id="agent-instructions-rich" class="m-instructions-content" data-instructions-content contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="agent-instructions-label" aria-describedby="agent-instructions-count" spellcheck="true" data-placeholder="Tono de atención, límites y situaciones que requieren intervención humana."></div>
                        <small class="m-instructions-count muted" id="agent-instructions-count" data-instructions-count>0 / 4000</small>
                    </div>
                </div>
                <x-field name="knowledge" id-prefix="agent" label="Información de la campaña" type="textarea" :value="$agentSettings['knowledge']??''" :use-old="false" maxlength="12000" full placeholder="Horarios, productos, políticas y respuestas que el agente puede utilizar." />
            </div>
            @include('marketing.conversation-resources')
            @include('marketing.conversation-questions-editor')
            <dl class="m-agent-connections"><div><dt>Conexión de IA</dt><dd class="{{ $agentConnectionReady?'is-ready':'is-pending' }}">{{ $agentConnectionReady?'Configurada':'Pendiente de conexión' }}</dd></div><div><dt>Conexión de WhatsApp</dt><dd class="{{ $replyConnectionReady?'is-ready':'is-pending' }}">{{ $replyConnectionReady?'Configurada':'Pendiente de conexión' }}</dd></div></dl>
            <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit">Guardar agente</button></div>
        </form>
    </div>
</dialog>
@include('marketing.conversation-resource-dialogs')
@endif
<dialog class="marketing-create-dialog conversation-feedback-dialog" id="conversation-feedback" aria-labelledby="conversation-feedback-title" aria-describedby="conversation-feedback-body">
    <div class="m-view"><header class="marketing-create-heading"><h2 id="conversation-feedback-title">Conversaciones</h2><button class="btn" type="button" data-dialog-close aria-label="Cerrar mensaje"><x-icon name="close" /></button></header><p id="conversation-feedback-body"></p><div class="m-form-actions"><button class="btn primary" type="button" data-dialog-close>Cerrar</button></div></div>
</dialog>
<dialog class="marketing-create-dialog conversation-feedback-dialog" id="conversation-replace-draft" aria-labelledby="conversation-replace-title" aria-describedby="conversation-replace-description">
    <div class="m-view"><header class="marketing-create-heading"><h2 id="conversation-replace-title">Ya tienes una respuesta escrita</h2><button class="btn" type="button" data-dialog-close aria-label="Conservar respuesta y cerrar"><x-icon name="close" /></button></header><p id="conversation-replace-description">La nueva sugerencia reemplazará tu texto cuando esté lista. Podrás revisarla y editarla antes de enviarla.</p><div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Conservar texto</button><button class="btn primary" type="button" data-confirm-replace>Sugerir y reemplazar</button></div></div>
</dialog>

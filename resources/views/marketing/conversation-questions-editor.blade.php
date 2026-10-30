<section class="m-saved-questions" data-questions-editor data-campaign-id="{{ $agentCampaign->id }}" data-resource-index-url="{{ route('marketing.campaigns.resources.index',$agentCampaign) }}" aria-labelledby="agent-questions-title">
    <input type="hidden" name="questions_json" data-questions-value value="{{ json_encode($agentSettings['questions']??[], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) }}">
    <script type="application/json" data-question-examples>@json(\App\Support\ConversationQuestions::defaults())</script>
    <script type="application/json" data-question-resources>@json($agentResources ?? [])</script>
    <div class="m-question-section-heading"><div><h3 id="agent-questions-title">Preguntas con opciones</h3><p class="muted small">Guarda preguntas y define cuándo las usará este agente.</p></div><div class="m-row-actions"><button class="btn" type="button" data-add-question-examples>Agregar ejemplos</button><button class="btn" type="button" data-new-question>Crear pregunta</button></div></div>
    <p class="muted small m-question-help">En Automático se envían al cumplirse el momento configurado. En Supervisado, usa Sugerir respuesta para revisarlas antes de enviar. Las opciones pueden continuar la conversación, pedir un asesor, desactivar la IA o enviar un archivo de esta campaña.</p>
    <div class="m-question-edit-list" data-question-edit-list></div>
    <p class="muted small" data-questions-empty>Agrega los ejemplos para empezar o crea tu propia pregunta.</p>
</section>

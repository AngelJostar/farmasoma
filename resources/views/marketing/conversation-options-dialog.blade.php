<dialog class="marketing-create-dialog conversation-options-dialog" id="conversation-options" aria-labelledby="conversation-options-title">
    <div class="m-view">
        <header class="marketing-create-heading"><div><h2 id="conversation-options-title">Agregar opciones</h2><p class="muted">Preguntas de {{ $selected->campaign?->name??'esta conversación' }}</p></div><button class="btn" type="button" data-dialog-close aria-label="Cerrar preguntas"><x-icon name="close" /></button></header>
        <p class="muted small">Selecciona una pregunta guardada. Podrás revisar su texto y opciones antes de enviarla.</p>
        <div class="m-question-choices" data-question-choices></div>
        <p class="muted small" data-question-choices-empty hidden>{{ $selected->campaign_id?'Todavía no hay preguntas habilitadas. Selecciona la campaña y abre Configurar agente → Preguntas con opciones para crearlas.':'Asigna esta conversación a una campaña para utilizar sus preguntas guardadas.' }}</p>
        <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button></div>
    </div>
</dialog>

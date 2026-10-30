<dialog class="marketing-create-dialog conversation-mode-dialog" id="conversation-mode-dialog" aria-labelledby="conversation-mode-title" aria-describedby="conversation-mode-contact">
    <div class="m-view">
        <header class="marketing-create-heading"><div><h2 id="conversation-mode-title">Modo de IA</h2><p class="muted" id="conversation-mode-contact"></p></div><button class="btn" type="button" data-dialog-close aria-label="Cerrar modo de IA"><x-icon name="close" /></button></header>
        <form data-conversation-mode-form method="post" novalidate>
            @csrf @method('patch')
            <fieldset class="m-mode-options"><legend>Cómo atender esta conversación</legend>
                <label class="m-mode-option"><input type="radio" name="mode" value="automatic"><span class="m-mode-option-icon"><x-icon name="automation" size="20" /></span><span><strong>Automático</strong><small>La IA responde y envía sola a los mensajes nuevos que lleguen después de activarlo.</small></span></label>
                <label class="m-mode-option"><input type="radio" name="mode" value="supervised"><span class="m-mode-option-icon"><x-icon name="shield" size="20" /></span><span><strong>Supervisado</strong><small>La IA sugiere una respuesta. Una persona la revisa y decide cuándo enviarla.</small></span></label>
                <label class="m-mode-option"><input type="radio" name="mode" value="off"><span class="m-mode-option-icon"><x-icon name="close" size="20" /></span><span><strong>IA desactivada</strong><small>La IA no genera ni envía respuestas. Puedes responder manualmente.</small></span></label>
            </fieldset>
            <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit">Guardar estado</button></div>
        </form>
    </div>
</dialog>

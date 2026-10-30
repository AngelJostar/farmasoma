<dialog class="marketing-create-dialog conversation-resource-dialog" id="conversation-resource-editor" aria-labelledby="resource-editor-title">
    <div class="m-view">
        <header class="marketing-create-heading"><div><h2 id="resource-editor-title">Subir recurso</h2><p class="muted">{{ $agentCampaign->name }}</p></div><button class="btn" type="button" data-dialog-close aria-label="Cerrar recurso"><x-icon name="close" /></button></header>
        <form method="post" enctype="multipart/form-data" data-resource-form>
            @csrf
            <div class="m-form-grid">
                <div class="m-field full" data-resource-file-field><label for="resource-file">Archivo *</label><input class="input" type="file" id="resource-file" name="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required><small class="muted" data-resource-file-help>PDF, JPG o PNG.</small></div>
                <div class="m-field full"><label for="resource-name">Nombre del recurso *</label><input class="input" id="resource-name" name="name" maxlength="100" required placeholder="Ej.: Flyer de la plataforma"></div>
                <div class="m-field full"><label for="resource-description">Descripción</label><textarea class="input m-textarea" id="resource-description" name="description" maxlength="1000" placeholder="Describe qué contiene y en qué situaciones sería útil."></textarea></div>
                <label class="m-check full"><input type="checkbox" name="enabled" value="1" checked>Recurso activo</label>
                <label class="m-check full"><input type="checkbox" name="auto_send" value="1">Permitir que la IA envíe este archivo</label>
                <div class="m-field full" data-resource-send-field hidden><label for="resource-send-condition">Cuándo enviarlo *</label><textarea class="input m-textarea" id="resource-send-condition" name="send_condition" maxlength="1000" placeholder="Ej.: Cuando el cliente pida una presentación de la plataforma o confirme que quiere recibir el flyer."></textarea><small class="muted">Describe el momento en que el agente debe compartir este archivo.</small></div>
                <p class="muted small full m-resource-send-help">En Automático, la IA puede enviarlo cuando se cumpla esta condición. En Supervisado, podrás revisar el archivo y su texto antes de enviarlos. Para WhatsApp: imágenes de hasta 5 MB y PDF de hasta 10 MB.</p>
            </div>
            <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit" data-resource-save>Subir archivo</button></div>
        </form>
    </div>
</dialog>
<dialog class="marketing-create-dialog conversation-resource-feedback" id="conversation-resource-archive" aria-labelledby="resource-archive-title" aria-describedby="resource-archive-description">
    <div class="m-view"><header class="marketing-create-heading"><h2 id="resource-archive-title">Archivar recurso</h2><button class="btn" type="button" data-dialog-close aria-label="Cerrar archivo de recurso"><x-icon name="close" /></button></header><p id="resource-archive-description">El recurso se retirará de la lista disponible. Puedes recuperarlo desde Archivados.</p><p class="m-resource-archive-name" data-resource-archive-name></p><form data-resource-archive-form><div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit">Archivar</button></div></form></div>
</dialog>
<dialog class="marketing-create-dialog conversation-resource-feedback" id="conversation-resource-feedback" aria-labelledby="resource-feedback-title" aria-describedby="resource-feedback-message">
    <div class="m-view"><header class="marketing-create-heading"><h2 id="resource-feedback-title">Recursos de la IA</h2><button class="btn" type="button" data-dialog-close aria-label="Cerrar mensaje de recursos"><x-icon name="close" /></button></header><p id="resource-feedback-message"></p><div class="m-form-actions"><button class="btn primary" type="button" data-dialog-close>Cerrar</button></div></div>
</dialog>

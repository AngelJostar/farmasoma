<section class="m-agent-resources" data-agent-resources data-index-url="{{ route('marketing.campaigns.resources.index', $agentCampaign) }}" data-store-url="{{ route('marketing.campaigns.resources.store', $agentCampaign) }}" data-limits="{{ json_encode($agentResourceLimits ?? ['max_file_kb'=>10240,'max_files'=>20,'max_total_kb'=>102400]) }}" aria-labelledby="agent-resources-title">
    <script type="application/json" data-resource-records>@json($agentResources ?? [])</script>
    <div class="m-resource-section-heading"><div><h3 id="agent-resources-title">Recursos de la IA</h3><p class="muted small">Guarda flyers, imágenes y documentos de esta campaña.</p></div><button class="btn" type="button" data-resource-upload><x-icon name="plus" :size="15" />Subir archivo</button></div>
    <p class="muted small m-resource-help">Los archivos y sus cambios se guardan por separado de «Guardar agente». En cada recurso puedes permitir su envío por la IA y definir cuándo compartirlo.</p>
    <div class="m-resource-library-meta"><span class="muted small" data-resource-limits></span><button class="btn" type="button" data-resource-refresh>Actualizar lista</button></div>
    <div class="m-resource-list" data-resource-list></div>
    <div class="m-resource-empty" data-resource-empty><x-icon name="report" :size="25" /><div><strong>Aún no hay recursos</strong><p>Sube el flyer de la plataforma u otro documento de apoyo.</p></div></div>
    <details class="m-resource-archived" data-resource-archived hidden><summary>Archivados <span data-resource-archived-count></span></summary><div class="m-resource-list" data-resource-archived-list></div></details>
    <span class="m-resource-announcement" data-resource-announcement role="status" aria-live="polite"></span>
</section>

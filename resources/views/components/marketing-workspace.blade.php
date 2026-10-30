@props(['label'])
<section class="marketing-workspace-panel marketing-unified-panel" aria-label="{{ $label }}">
    <header class="marketing-dashboard-header">
        <nav class="marketing-dashboard-tabs" aria-label="Secciones de {{ $label }}">{{ $navigation }}</nav>
        @isset($actions)<div class="marketing-dashboard-actions">{{ $actions }}</div>@endisset
    </header>
    @isset($subnav)<nav class="marketing-settings-nav" aria-label="Opciones de {{ $label }}">{{ $subnav }}</nav>@endisset
    <div class="marketing-unified-content">{{ $slot }}</div>
</section>

<!doctype html>
<html lang="es-MX" class="sas-nexo-theme sas-theme-hr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{{ $title }}</title>
        <link rel="stylesheet" href="{{ asset('hr-suite/assets/css/styles.css') }}">
        <link rel="stylesheet" href="{{ asset('modules/human-resources/training.css') }}">
        <link rel="stylesheet" href="{{ asset('css/sas-nexo-theme.css') }}?v={{ filemtime(public_path('css/sas-nexo-theme.css')) }}">
    </head>
    <body class="hr-suite-embedded training-embedded">
        <p style="margin:0 0 12px;color:var(--muted);font-size:.8rem">Los datos de este módulo se guardan en este navegador.</p>
        <div id="app"></div>
        <div id="toast-region" class="toast-region" aria-live="polite"></div>
        <script nonce="{{ $cspNonce }}">window.HR_SUITE_CONFIG = { storageScope: @json((string) auth()->id()) };</script>
        <script nonce="{{ $cspNonce }}" type="module" src="{{ asset('modules/human-resources/training.js') }}"></script>
    <script src="{{ asset('js/operations-actions.js') }}" defer></script>
</body>
</html>

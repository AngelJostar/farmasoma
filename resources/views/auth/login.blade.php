<!doctype html>
<html lang="es">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Iniciar sesión | Farmasoma</title>
    <meta name="description" content="Acceso al hub de marketing de Farmasoma." />
    <link rel="stylesheet" href="{{ asset('css/styles.css') }}" />
    <link rel="stylesheet" href="{{ asset('css/login.css') }}" />
    <script src="{{ asset('js/access.js') }}" defer></script>
  </head>
  <body class="login-page" data-login-errors="{{ $errors->any() ? '1' : '0' }}">
    <header class="login-header">
      <a class="brand" href="{{ route('home') }}" aria-label="Farmasoma inicio">
        <span class="brand-name">FARMASOMA</span>
        <span class="brand-tagline">PHARMACEUTICAL · BIOTECH · AI</span>
      </a>
      <a class="back-link" href="{{ route('home') }}">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h14" /></svg>
        Volver al sitio
      </a>
    </header>

    <main class="login-layout">
      <section class="login-form-panel" aria-labelledby="login-title">
        <div class="login-form-content">
          <div class="login-symbol" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="10" width="14" height="11" rx="2" /><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3" /></svg>
          </div>
          <p class="kicker">HUB DE MARKETING</p>
          <h1 id="login-title">Bienvenido a<br />Farmasoma.</h1>
          <p class="login-intro">El próximo paso para conectar tu equipo, tus ideas y tu marca.</p>

          <form id="login-form" method="post" action="{{ route('login.store') }}" aria-describedby="preview-note">
          @csrf
            <div class="form-field">
              <label for="username">Usuario</label>
              <input id="username" name="username" value="{{ old('username') }}" type="text" placeholder="Ingresa tu usuario" autocomplete="username" autocapitalize="none" spellcheck="false" required />
            </div>
            <div class="form-field">
              <label for="password">Contraseña</label>
              <div class="password-field">
                <input id="password" name="password" type="password" placeholder="Ingresa tu contraseña" autocomplete="current-password" required />
                <button class="password-toggle" type="button" aria-label="Mostrar contraseña" aria-pressed="false" aria-controls="password">
                  <svg class="eye-open" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
                  <svg class="eye-closed" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 3 18 18M10.6 5.1 12 5c6.5 0 10 7 10 7a20 20 0 0 1-3.2 4M6.5 6.5C3.5 8.6 2 12 2 12s3.5 7 10 7a11 11 0 0 0 5.5-1.5M10 10a3 3 0 0 0 4 4" /></svg>
                </button>
              </div>
            </div>
            <button class="login-submit" type="submit">
              Iniciar sesión
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 5 7 7-7 7M5 12h14" /></svg>
            </button>
            <p class="preview-note" id="preview-note">Acceso al panel de marketing de Farmasoma. <a class="privacy-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">Aviso de privacidad</a>.</p>
            <p class="login-status" id="login-status" role="status" aria-live="polite" aria-atomic="true">{{ $errors->first() }}</p>
          </form>
        </div>
        <footer class="login-footer">Farmasoma · Pharmaceutical · Biotech · AI</footer>
      </section>

      <aside class="login-visual" aria-label="Hub de marketing de Farmasoma">
        <div class="login-visual-content">
          <span class="hub-label"><span></span> CENTRAL DE MARKETING</span>
          <h2>Una marca.<br />Un equipo.<br /><span>Un mismo lugar.</span></h2>
          <p>El espacio de Farmasoma para dar vida a las próximas ideas.</p>
          <div class="visual-footer"><span>CIENCIA · TECNOLOGÍA · SALUD</span><span>FARMASOMA</span></div>
        </div>
      </aside>
    </main>
  </body>
</html>

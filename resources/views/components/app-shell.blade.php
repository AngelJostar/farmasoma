@php
    $roleLabels = \App\Models\User::ROLES + \App\Models\User::OPERATIONAL_ROLES;
    $suppressGlobalMessages = request()->routeIs('security.index') && request()->query('section') === 'branches';
@endphp
<a class="skip-link" href="#workspace">Ir al contenido</a>
<div class="app-shell operations-shell" id="app-shell">
    <button class="sidebar-backdrop" id="sidebar-backdrop" aria-label="Cerrar menú de navegación" hidden></button>
    @include('partials.operations-navigation-data')
    <main class="content-shell">
        <header class="sas-topbar">
            <div class="topbar-title-group"><button class="mobile-menu-toggle" id="mobile-menu-toggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="marketing-sidebar"><x-icon name="menu"/></button><div><span class="sas-eyebrow">GESTIÓN EMPRESARIAL</span><h1>{{ $title }}</h1></div></div>
            <div class="sas-account">
                @isset($actions)<div class="topbar-actions">{{ $actions }}</div>@endisset
                <span class="sas-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span>
                <span class="account-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ $roleLabels[auth()->user()->role] ?? auth()->user()->role }}</small></span>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="sas-logout" type="submit"><x-icon name="logout"/><span>Cerrar sesión</span></button></form>
            </div>
        </header>
        <section class="view operations-view" id="workspace" tabindex="-1">
            @if(!$suppressGlobalMessages && session('status'))<x-system-message-dialog :message="session('status')"/>@endif
            @if(!$suppressGlobalMessages && $errors->any())<div class="error-list"><strong>Revisa los datos capturados.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            {{ $slot }}
        </section>
        <footer class="workspace-footer"><span>Farmasoma · Gestión empresarial</span><a href="{{ route('privacy') }}" target="_blank" rel="noopener">Aviso de privacidad</a></footer>
    </main>
</div>

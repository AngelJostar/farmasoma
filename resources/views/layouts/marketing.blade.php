@php
    $preferences=\App\Models\WorkspaceSetting::preferences();
    $navigation=['dashboard'=>['Panel general','summary','marketing.dashboard'],'campaigns'=>['Campañas','campaign','marketing.campaigns.index'],'leads'=>['Leads','users','marketing.leads.index'],'conversations'=>['Conversaciones','conversation','marketing.conversations'],'reports'=>['Reportes','report','marketing.reports'],'users'=>['Usuarios','users','marketing.users.index'],'settings'=>['Configuración','settings','marketing.settings']];
    $unifiedMarketing=request()->routeIs('marketing.dashboard','marketing.conversations','marketing.campaigns.*','marketing.leads.*','marketing.reports','marketing.users.*','marketing.settings','marketing.companies.edit','marketing.facebook.*','marketing.instagram.*');
    $scope=$scope??['company_id'=>'all','campaign_id'=>'all'];
@endphp
<!doctype html>
<html lang="es" class="sas-theme-core">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>@yield('title','Central de marketing') | Farmasoma</title>
    @foreach(['sas-marketing-shell','marketing-leadflow','company-favorites','dashboard','app','views','native'] as $css)<link rel="stylesheet" href="{{ asset('css/marketing/'.$css.'.css') }}">@endforeach
    <link rel="stylesheet" href="{{ asset('css/marketing/campaigns.css') }}">
    <link rel="stylesheet" href="{{ asset('css/marketing/workspace.css') }}">
    @if(request()->routeIs('marketing.facebook.*'))<link rel="stylesheet" href="{{ asset('css/marketing/facebook-channel.css') }}">@endif
    @if(request()->routeIs('marketing.instagram.*'))<link rel="stylesheet" href="{{ asset('css/marketing/instagram-channel.css') }}">@endif
    <script src="{{ asset('js/marketing.js') }}" defer></script>
    @if($unifiedMarketing)<script src="{{ asset('js/marketing-workspace.js') }}" defer></script>@endif
    @if(request()->routeIs('marketing.conversations'))
        <link rel="stylesheet" href="{{ asset('css/marketing/conversation-agent.css') }}">
        <link rel="stylesheet" href="{{ asset('css/marketing/conversation-resources.css') }}">
        <link rel="stylesheet" href="{{ asset('css/marketing/conversation-workspace.css') }}">
        <script src="{{ asset('js/instructions-editor.js') }}" defer></script>
        <script src="{{ asset('js/conversation-questions.js') }}" defer></script>
        <script src="{{ asset('js/conversation-resources.js') }}" defer></script>
        <script src="{{ asset('js/conversation-agent.js') }}" defer></script>
        <script src="{{ asset('js/conversation-live.js') }}" defer></script>
        <script src="{{ asset('js/conversation-handoff.js') }}" defer></script>
    @endif
    <link rel="stylesheet" href="{{ asset('css/farmasoma-unified.css') }}?v={{ filemtime(public_path('css/farmasoma-unified.css')) }}">
</head>
<body>
<a class="skip-link" href="#workspace">Ir al contenido</a>
<div class="sas-app-shell" id="app-shell">
    <button class="sidebar-backdrop" id="sidebar-backdrop" aria-label="Cerrar menú de navegación" hidden></button>
    @include('partials.operations-navigation-data')
    <section class="sas-page">
        <header class="sas-topbar">
            <div class="topbar-title-group"><button class="mobile-menu-toggle" id="mobile-menu-toggle" type="button" aria-label="Abrir menú" aria-expanded="false" aria-controls="marketing-sidebar"><x-icon name="menu" /></button><div><span class="sas-eyebrow">{{ $preferences['workspace_name']??'Central de marketing' }}</span><h1>@yield('title','Panel general')</h1></div></div>
            <div class="sas-account"><span class="sas-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,1)) }}</span><span class="account-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ \App\Models\User::ROLES[auth()->user()->role]??auth()->user()->role }}</small></span><form method="post" action="{{ route('logout') }}">@csrf<button class="sas-logout" type="submit" aria-label="Cerrar sesión"><x-icon name="logout" /><span>Cerrar sesión</span></button></form></div>
        </header>
        <main class="sas-view leadflow {{ $unifiedMarketing&&!request()->routeIs('marketing.dashboard')?'marketing-unified':'' }} {{ request()->routeIs('marketing.conversations')?'marketing-conversations-workspace':'' }}" id="workspace" tabindex="-1">
            @if(session('status'))<div class="native-alert" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="native-errors" role="alert"><strong>No se pudieron guardar los cambios.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            @yield('content')
            @if(auth()->user()->canManage())
                @if(request()->routeIs('marketing.dashboard')) @include('marketing.company-create-dialog') @endif
                @if(!request()->routeIs('marketing.conversations','marketing.leads.*','marketing.campaigns.history','marketing.facebook.*','marketing.instagram.*')) @include('marketing.campaign-create-dialog') @endif
            @endif
        </main>
        <footer class="workspace-footer"><span>Farmasoma · Hub de marketing</span><a href="{{ route('privacy') }}" target="_blank" rel="noopener">Aviso de privacidad</a><span>Espacio de trabajo</span></footer>
    </section>
</div>
</body></html>

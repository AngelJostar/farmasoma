@extends('layouts.marketing')
@section('title','Instagram')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
@php
    $activeCompany=$company->status==='active';
    $facebookReady=$facebookConnection?->status==='connected' && $facebookConnection->verified_at;
    $samePage=$connection && $facebookConnection && $connection->page_id===$facebookConnection->page_id && (int)$connection->facebook_connection_id===(int)$facebookConnection->id;
    $connected=$connection?->status==='connected' && $bindingIsCurrent;
@endphp
<x-marketing-workspace label="Instagram de {{ $company->name }}">
    <x-slot:navigation>
        <a class="is-active" href="#instagram-connection" aria-current="location"><x-icon name="instagram" />Conexión</a>
        <a href="#instagram-setup"><x-icon name="settings" />Preparar cuenta</a>
    </x-slot:navigation>
    <x-slot:actions><a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels'])) }}">Volver a canales</a></x-slot:actions>
    <x-slot:subnav>
        <span>{{ $company->name }}</span>
        <span class="badge {{ $connected?'green':'amber' }}">{{ $connected?'Cuenta verificada':($connection?'Revisar conexión':'Pendiente de conexión') }}</span>
        @if($facebookConnection)<a href="{{ route('marketing.facebook.show',$company) }}">Página: {{ $facebookConnection->page_name }}</a>@endif
    </x-slot:subnav>
    <div class="m-view instagram-workspace">
        @unless($activeCompany)<p class="m-notice">Activa la empresa para conectar su cuenta.</p>@endunless
        <section class="panel m-panel" id="instagram-connection" aria-labelledby="instagram-connection-title">
            <header class="m-panel-head"><div><h2 id="instagram-connection-title">Conectar Instagram</h2><p>Verifica la cuenta profesional vinculada a tu página de Facebook.</p></div></header>
            <div class="instagram-section-body">
                @if($connection)
                <div class="instagram-current-connection">
                    <div><strong>{{ $connection->name ?: '@'.$connection->username }}</strong><p><a href="https://www.instagram.com/{{ $connection->username }}/" target="_blank" rel="noopener noreferrer">{{ '@'.$connection->username }}</a></p><p>ID de Instagram: {{ $connection->instagram_user_id }}</p>@if($connection->verified_at)<p>Última verificación: {{ $connection->verified_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i') }}</p>@endif</div>
                    <form method="post" action="{{ route('marketing.instagram.verify',$company) }}">@csrf<button class="btn" @disabled(!$activeCompany || !$facebookReady || !$samePage)>Verificar conexión</button></form>
                </div>
                @if($connection->last_error)<p class="instagram-notice" role="status">{{ $connection->last_error }}</p>@endif
                @unless($samePage)<p class="instagram-notice">La página de Facebook cambió. Revisa la cuenta vinculada antes de continuar.</p>@endunless
                @if($connected)<p class="muted">La cuenta está verificada. La publicación de contenido y la atención de mensajes se configurarán en los siguientes pasos.</p>@endif
                @endif
                @if($facebookReady)
                    <div class="instagram-source"><x-icon name="facebook" /><div><strong>{{ $facebookConnection->page_name }}</strong><p>ID de página: {{ $facebookConnection->page_id }}</p><p>Meta identificará la cuenta de Instagram vinculada a esta página.</p></div></div>
                    <form method="post" action="{{ route('marketing.instagram.connect',$company) }}" class="instagram-detect-form">@csrf<input type="hidden" name="credential_type" value="stored"><button class="btn primary" @disabled(!$activeCompany)>Detectar cuenta vinculada</button><span class="muted small">Utiliza el acceso que ya guardaste para Facebook.</span></form>
                    <details class="instagram-credentials" @if($errors->has('meta_access_token') || $errors->has('credential_type')) open @endif>
                        <summary>Conectar con un nuevo token</summary>
                        <form method="post" action="{{ route('marketing.instagram.connect',$company) }}" class="m-view" autocomplete="off">@csrf
                            <x-field name="credential_type" label="Tipo de token" type="select" value="system" :options="['system'=>'Usuario del sistema (generado en Meta Business)','page'=>'Página de Facebook']" required />
                            <x-field name="meta_access_token" label="Token de Meta para Instagram" type="password" :use-old="false" required autocomplete="new-password" maxlength="8192" hint="Usa un token con acceso a la página y a su cuenta de Instagram. El acceso de Instagram se guarda cifrado por separado." />
                            <div><button class="btn primary" @disabled(!$activeCompany)>Verificar y guardar conexión</button></div>
                        </form>
                    </details>
                @else
                    <p>Primero conecta y verifica la página de Facebook de esta empresa.</p>
                    <a class="btn primary" href="{{ route('marketing.facebook.show',$company) }}">Abrir conexión de Facebook</a>
                @endif
            </div>
        </section>
        <section class="panel m-panel" id="instagram-setup" aria-labelledby="instagram-setup-title">
            <header class="m-panel-head"><div><h2 id="instagram-setup-title">Preparar la cuenta en Meta</h2><p>Completa estos pasos antes de verificar la conexión.</p></div></header>
            <div class="instagram-section-body">
                <ol class="instagram-setup-steps">
                    <li><strong>Cuenta profesional.</strong> Usa una cuenta de Instagram de empresa o creador para {{ $company->name }}.</li>
                    <li><strong>Vínculo con Facebook.</strong> Conecta esa cuenta con la página {{ $facebookConnection?->page_name??'de tu empresa' }} y asigna el acceso correspondiente al usuario del sistema en Meta.</li>
                    <li><strong>Permisos de la app.</strong> Configura la API de Instagram con inicio de sesión de Facebook. Para verificar la cuenta, incluye <code>instagram_basic</code>, <code>pages_show_list</code> y <code>pages_read_engagement</code> en el token. Para publicar más adelante, agrega <code>instagram_content_publish</code>.</li>
                </ol>
                <div class="instagram-form-actions"><a class="btn" href="https://business.facebook.com/settings/" target="_blank" rel="noopener noreferrer">Abrir Meta Business</a><a class="btn" href="https://developers.facebook.com/apps/" target="_blank" rel="noopener noreferrer">Abrir apps de Meta</a></div>
            </div>
        </section>
    </div>
</x-marketing-workspace>
@endsection

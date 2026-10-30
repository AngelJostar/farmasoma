@extends('layouts.marketing')
@section('title','Facebook')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
@php
    $connected=$connection?->status==='connected';
    $activeCompany=$company->status==='active';
    $publicationLabels=['draft'=>'Borrador','publishing'=>'Enviando','published'=>'Publicada','failed'=>'No publicada','uncertain'=>'Por confirmar en Facebook'];
@endphp
<x-marketing-workspace label="Facebook de {{ $company->name }}">
    <x-slot:navigation>
        <a class="is-active" href="#facebook-connection" aria-current="location"><x-icon name="facebook" />Conexión</a>
        <a href="#facebook-create"><x-icon name="edit" />Crear publicación</a>
        <a href="#facebook-publications"><x-icon name="report" />Publicaciones</a>
    </x-slot:navigation>
    <x-slot:actions><a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels'])) }}">Volver a canales</a></x-slot:actions>
    <x-slot:subnav>
        <span class="facebook-company">{{ $company->name }}</span>
        <span class="badge {{ $connected?'green':'amber' }}">{{ $connected?'Página verificada':($connection?'Revisar conexión':'Pendiente de conexión') }}</span>
        <span class="muted small">Publicaciones de texto y enlaces</span>
    </x-slot:subnav>
    <div class="m-view facebook-workspace">
        @unless($activeCompany)<p class="m-notice">Activa la empresa para conectar su página o publicar.</p>@endunless
        <section class="panel m-panel facebook-section" id="facebook-connection" aria-labelledby="facebook-connection-title">
            <header class="m-panel-head"><div><h2 id="facebook-connection-title">Conectar la página de Facebook</h2><p>Usa la página que administras para {{ $company->name }}.</p></div></header>
            <div class="facebook-section-body">
                @if($connection)
                <div class="facebook-current-connection"><div><strong>{{ $connection->page_name }}</strong><p>ID de página: {{ $connection->page_id }}</p>@if($connection->verified_at)<p>Última verificación: {{ $connection->verified_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i') }}</p>@endif</div>
                    <form method="post" action="{{ route('marketing.facebook.verify',$company) }}">@csrf<button class="btn" @disabled(!$activeCompany)>Verificar conexión</button></form>
                </div>
                @if($connection->last_error)<p class="facebook-notice" role="status">{{ $connection->last_error }}</p>@endif
                @endif
                <p class="muted">{{ $connected?'La identidad de la página está verificada. Facebook comprobará el permiso para publicar al enviar.':'Ingresa el ID de la página y el token generado en Meta. Verificaremos el acceso antes de guardar la conexión.' }}</p>
                <details class="facebook-credentials" @if(!$connection || $errors->has('page_id') || $errors->has('meta_access_token') || $errors->has('credential_type')) open @endif>
                    <summary>{{ $connection?'Actualizar conexión':'Datos de la conexión' }}</summary>
                    <form method="post" action="{{ route('marketing.facebook.connect',$company) }}" class="m-view facebook-connection-form" autocomplete="off">@csrf
                        <x-field name="page_id" label="Identificador de la página" :value="$connection?->page_id" required inputmode="numeric" autocomplete="off" pattern="[0-9]+" maxlength="40" hint="Es el ID de la página de Facebook, no el ID del usuario del sistema ni la cuenta de WhatsApp." />
                        <x-field name="credential_type" label="Tipo de token" type="select" value="system" :options="['system'=>'Usuario del sistema (generado en Meta Business)','page'=>'Página de Facebook']" required hint="Si lo generaste en Usuarios del sistema, elige la primera opción. Obtendremos y verificaremos el token de la página seleccionada." />
                        <x-field name="meta_access_token" label="Token de Meta" type="password" :use-old="false" required autocomplete="new-password" maxlength="8192" hint="Solo guardamos el token de la página, cifrado. El token del usuario del sistema se usa únicamente para conectar. Para publicar se necesita pages_manage_posts." />
                        <div class="facebook-form-actions"><button class="btn primary" @disabled(!$activeCompany)>Verificar y guardar conexión</button><a class="btn" href="https://business.facebook.com/settings/" target="_blank" rel="noopener noreferrer">Abrir Meta</a></div>
                    </form>
                </details>
            </div>
        </section>
        <section class="panel m-panel facebook-section" id="facebook-create" aria-labelledby="facebook-create-title">
            <header class="m-panel-head"><div><h2 id="facebook-create-title">Crear publicación</h2><p>Guarda el borrador y revisa el contenido antes de publicarlo.</p></div></header>
            <div class="facebook-section-body">
                @if($connected && $activeCompany)
                <form method="post" action="{{ route('marketing.facebook.draft',$company) }}" class="m-view">@csrf
                    <p class="facebook-destination"><x-icon name="facebook" /><span>Página de destino: <strong>{{ $connection->page_name }}</strong></span></p>
                    <x-field name="message" label="Texto de la publicación" type="textarea" required maxlength="5000" hint="Hasta 5,000 caracteres." />
                    <x-field name="link" label="Enlace (opcional)" type="url" maxlength="2000" placeholder="https://" />
                    <div class="facebook-form-actions"><button class="btn primary">Guardar borrador para revisar</button><span class="muted small">Guardar un borrador no publica nada.</span></div>
                </form>
                @else
                <div class="facebook-empty"><x-icon name="edit" /><div><strong>Conecta y verifica tu página para comenzar</strong><p>Después podrás guardar borradores y publicarlos desde aquí.</p></div></div>
                @endif
            </div>
        </section>
        <section class="panel m-panel facebook-section" id="facebook-publications" aria-labelledby="facebook-publications-title">
            <header class="m-panel-head"><div><h2 id="facebook-publications-title">Borradores y publicaciones</h2><p>Últimos 20 registros creados desde Farmasoma.</p></div></header>
            <div class="facebook-section-body facebook-publication-list">
                @forelse($publications as $publication)
                <article class="facebook-publication" id="publication-{{ $publication->id }}">
                    <header><div><strong>Página {{ $publication->page_id }}</strong><span class="muted small">{{ $publication->created_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i') }}</span></div><span class="badge {{ $publication->status==='published'?'green':(in_array($publication->status,['failed','uncertain'])?'amber':'purple') }}">{{ $publicationLabels[$publication->status]??$publication->status }}</span></header>
                    <div class="facebook-post-preview">{{ $publication->message }}</div>
                    @if($publication->link)<p class="facebook-post-link"><a href="{{ $publication->link }}" target="_blank" rel="noopener noreferrer">{{ $publication->link }}</a></p>@endif
                    @if($publication->last_error)<p class="facebook-notice">{{ $publication->last_error }}</p>@endif
                    @if($publication->status==='draft')
                        @if($connected && $activeCompany && $publication->page_id===$connection->page_id)
                        <form method="post" action="{{ route('marketing.facebook.publish',[$company,$publication]) }}" class="facebook-publish-form">@csrf
                            <label class="facebook-publish-confirm"><input type="checkbox" name="confirmed" value="1" required><span>Confirmo publicar este contenido en <strong>{{ $connection->page_name }}</strong>. Será visible en Facebook.</span></label>
                            <button class="btn primary" type="submit">Publicar en Facebook</button>
                        </form>
                        @else<p class="muted small">Para publicar este borrador, verifica la conexión de la página {{ $publication->page_id }}.</p>@endif
                    @elseif($publication->status==='published')
                        <a class="btn" href="https://www.facebook.com/{{ $publication->provider_post_id }}" target="_blank" rel="noopener noreferrer">Ver publicación en Facebook</a>
                    @elseif($publication->status==='uncertain' || $publication->status==='publishing')
                        <p class="muted small">Comprueba la página de Facebook antes de crear otra publicación. Este registro no se reenviará automáticamente.</p>
                        <a class="btn" href="https://www.facebook.com/{{ $publication->page_id }}" target="_blank" rel="noopener noreferrer">Abrir página</a>
                    @endif
                </article>
                @empty
                <div class="facebook-empty"><x-icon name="report" /><div><strong>Todavía no hay publicaciones</strong><p>Los borradores y sus resultados aparecerán aquí.</p></div></div>
                @endforelse
            </div>
        </section>
    </div>
</x-marketing-workspace>
@endsection

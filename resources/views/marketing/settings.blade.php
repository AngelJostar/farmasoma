@extends('layouts.marketing')
@section('title','Configuración')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Configuración del espacio">
    <x-slot:navigation>
        <a class="is-active" href="#workspace-preferences" aria-current="location"><x-icon name="settings" />Preferencias</a>
        <a href="#automations"><x-icon name="link" />Integraciones</a>
        @if($company)<a href="#selected-company"><x-icon name="company" />Empresa seleccionada</a>@endif
    </x-slot:navigation>
    <x-slot:actions>
        @if(auth()->user()->canManage())<button class="btn primary" type="submit" form="workspace-settings">Guardar preferencias</button>@endif
    </x-slot:actions>
    <x-slot:subnav>
        <a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels'])) }}"><x-icon name="settings" />Configurar canales</a>
        <a class="btn" href="#automations"><x-icon name="automation" />Automatizaciones</a>
        @if($company && auth()->user()->canManage())<a class="btn" href="{{ route('marketing.companies.edit',array_merge($scope,['company'=>$company->id])) }}"><x-icon name="edit" />Editar empresa</a>@endif
    </x-slot:subnav>
    <section class="m-view">
        <p class="m-context-note">Las preferencias se aplican a todo el espacio, independientemente de la empresa seleccionada.</p>
        <section id="workspace-preferences" aria-labelledby="workspace-preferences-title">
            <form class="panel m-form-panel" id="workspace-settings" method="post" action="{{ route('marketing.settings.update') }}">
                @csrf @method('patch')
                <h2 id="workspace-preferences-title">Preferencias del espacio</h2>
                <div class="m-form-grid">
                    <x-field name="workspace_name" label="Nombre del espacio" :value="$preferences['workspace_name']??'Central de marketing'" required maxlength="200" />
                    <x-field name="timezone" label="Zona horaria" :value="$preferences['timezone']??'America/Mexico_City'" required maxlength="100" />
                </div>
            </form>
        </section>
        <section class="panel m-panel" id="automations" aria-labelledby="automations-title">
            <div class="panel-head m-panel-head"><h2 id="automations-title">Integraciones</h2></div>
            <div class="m-panel-body m-integration-grid">
                @foreach([['WhatsApp Cloud API','Recibe mensajes y prepara respuestas revisadas desde Conversaciones.','conversation'],['Meta Ads','Campañas, resultados y activos de Facebook e Instagram.','campaign'],['Automatizaciones','Respuestas y seguimiento a partir de eventos reales.','automation']] as [$title,$description,$icon])
                    <article class="m-integration">
                        <div class="m-integration-top"><x-icon :name="$icon" size="23" /><span class="badge {{ $loop->first?'blue':'amber' }}">{{ $loop->first?'Receptor preparado':'Pendiente de integración' }}</span></div>
                        <h3>{{ $title }}</h3><p class="muted small">{{ $description }}</p>
                        @if($loop->first)<a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels','channel'=>'whatsapp'])) }}">Consultar estado</a>@endif
                    </article>
                @endforeach
            </div>
        </section>
        <div class="m-notice"><x-icon name="shield" /><div><strong>Conexión y estado de los canales</strong><p>Consulta en WhatsApp si la configuración está lista y si ya se recibieron mensajes. La generación de borradores con IA requiere configurar la clave de OpenAI. Las demás integraciones siguen pendientes.</p></div></div>
        @if($company)
            <section class="panel m-panel" id="selected-company" aria-labelledby="selected-company-title">
                <div class="panel-head m-panel-head"><h2 id="selected-company-title">Empresa seleccionada</h2></div>
                <div class="m-panel-body">
                    @foreach(['Empresa'=>$company->name,'Sitio web'=>$company->website,'Industria'=>$company->industry] as $label=>$value)<div class="detail-row m-detail-row"><span>{{ $label }}</span><strong>{{ $value?:'—' }}</strong></div>@endforeach
                </div>
            </section>
        @endif
    </section>
</x-marketing-workspace>
@endsection

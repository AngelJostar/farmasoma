@extends('layouts.marketing')
@section('title','Panel general')
@section('content')
<div class="marketing-dashboard">
@include('marketing.scope')
<section class="marketing-workspace-panel" aria-label="Espacio de marketing">
    <header class="marketing-dashboard-header"><nav class="marketing-dashboard-tabs" aria-label="Secciones del panel de marketing"><a class="{{ $tab==='summary'?'is-active':'' }}" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'summary'])) }}"><x-icon name="summary" />Resumen</a><a href="{{ route('marketing.reports',$scope) }}"><x-icon name="report" />Reportes</a><a class="{{ $tab==='channels'?'is-active':'' }}" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels'])) }}"><x-icon name="settings" />Configuraciones</a></nav><div class="marketing-dashboard-actions"><a class="btn" href="{{ route('marketing.campaigns.index',$scope) }}"><x-icon name="campaign" />Ver campañas</a>@if($tab==='summary')<a class="btn primary" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'channels'])) }}"><x-icon name="settings" />Configurar canales</a>@endif</div></header>
    @if($tab==='summary')
    <section class="marketing-overview" aria-label="Resumen de marketing">
        <div class="m-view"><x-stats :items="$stats" /></div>
        <div class="marketing-overview-grid">
            <div class="panel pad"><div class="panel-head"><h2>Conversaciones recientes</h2><a class="btn" href="{{ route('marketing.conversations',$scope) }}">Ver todas</a></div>@forelse($recent as $item)<a class="conversation-item" href="{{ route('marketing.conversations',array_merge($scope,['conversation'=>$item->id])) }}"><span class="avatar">{{ mb_substr($item->contact_name?:$item->lead?->name?:'C',0,1) }}</span><span><strong>{{ $item->contact_name?:$item->lead?->name?:'Contacto' }}</strong><br><span class="muted small">{{ $item->last_message?:'Conversación registrada' }}</span></span></a>@empty<div class="marketing-dashboard-empty"><x-icon name="conversation" /><span>Todavía no hay conversaciones para esta selección.</span></div>@endforelse</div>
            <div class="panel pad"><h2>Estado de los leads</h2>@foreach(\App\Models\Lead::STATUSES as $key=>$label)<div class="detail-row"><span>{{ $label }}</span><strong>{{ $stages[$key]??0 }}</strong></div><progress class="marketing-lead-progress" max="{{ max(1,$stats['Leads']) }}" value="{{ $stages[$key]??0 }}" aria-label="{{ $label }}"></progress>@endforeach</div>
            <div class="panel pad"><h2>Campañas con más leads</h2>@forelse($top as $item)<div class="detail-row"><span>{{ $item->name }}</span><strong>{{ $item->leads_count }} leads</strong></div>@empty<div class="marketing-dashboard-empty"><x-icon name="campaign" /><span>No hay campañas en esta selección.</span></div>@endforelse</div>
            <div class="panel pad"><h2>Actividad reciente</h2>@forelse($activity as $item)<div class="detail-section"><strong>{{ $item->description }}</strong><p class="muted small">{{ $item->created_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i') }}</p></div>@empty<div class="marketing-dashboard-empty"><x-icon name="clock" /><span>La actividad de tu equipo aparecerá aquí.</span></div>@endforelse</div>
        </div>
    </section>
    @else
    @include('marketing.channels')
    @endif
</section>
</div>
@endsection

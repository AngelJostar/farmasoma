@extends('layouts.marketing')
@section('title','Detalle del lead')
@section('content')
<section class="m-view"><div class="m-page-head"><div><h1>{{ $lead->name }}</h1><p class="muted">Información comercial y seguimiento del contacto.</p></div><div class="m-row-actions"><a class="btn" href="{{ route('marketing.leads.index',$scope) }}">Volver</a>@if(auth()->user()->canEditLeads())<a class="btn primary" href="{{ route('marketing.leads.edit',$lead) }}">Editar lead</a>@endif</div></div>
<section class="panel m-panel"><div class="panel-head m-panel-head"><h2>Datos del contacto</h2><x-badge :status="$lead->status" :labels="\App\Models\Lead::STATUSES" /></div><div class="m-panel-body">
@foreach(['Empresa'=>$lead->company->name,'Campaña'=>$lead->campaign?->name??'Sin campaña','Teléfono'=>$lead->phone,'Correo'=>$lead->email,'Fuente'=>$lead->source,'Asesor'=>$lead->advisor?->name??'Sin asignar','Creado'=>$lead->created_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i')] as $label=>$value)<div class="detail-row m-detail-row"><span>{{ $label }}</span><strong>{{ $value?:'—' }}</strong></div>@endforeach
<h3>Notas</h3><p class="m-prewrap">{{ $lead->notes?:'Sin notas registradas.' }}</p><x-referral :referral="$lead->referral" :attribution="$lead->attribution" :campaign="$lead->campaign" />
</div></section></section>
@endsection

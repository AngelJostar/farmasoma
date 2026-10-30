@extends('layouts.marketing')
@section('title','Detalle del lead')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Detalle del lead">
    <x-slot:navigation><a href="{{ route('marketing.leads.index',$scope) }}"><x-icon name="users" />Contactos</a><a class="is-active" href="#lead-details" aria-current="location"><x-icon name="info" />Detalle del lead</a></x-slot:navigation>
    <x-slot:actions>@if(auth()->user()->canEditLeads())<a class="btn primary" href="{{ route('marketing.leads.edit',$lead) }}"><x-icon name="edit" />Editar lead</a>@endif</x-slot:actions>
    <x-slot:subnav><a href="#lead-details" aria-current="location">Datos del contacto</a><a href="#lead-notes">Notas y origen</a><a href="{{ route('marketing.leads.index',$scope) }}">Volver a contactos</a></x-slot:subnav>
    <section class="m-view">
<section class="panel m-panel" id="lead-details"><div class="panel-head m-panel-head"><h2>{{ $lead->name }}</h2><x-badge :status="$lead->status" :labels="\App\Models\Lead::STATUSES" /></div><div class="m-panel-body">
@foreach(['Empresa'=>$lead->company->name,'Campaña'=>$lead->campaign?->name??'Sin campaña','Teléfono'=>$lead->phone,'Correo'=>$lead->email,'Fuente'=>$lead->source,'Asesor'=>$lead->advisor?->name??'Sin asignar','Creado'=>$lead->created_at->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i')] as $label=>$value)<div class="detail-row m-detail-row"><span>{{ $label }}</span><strong>{{ $value?:'—' }}</strong></div>@endforeach
<h3 id="lead-notes">Notas</h3><p class="m-prewrap">{{ $lead->notes?:'Sin notas registradas.' }}</p><x-referral :referral="$lead->referral" :attribution="$lead->attribution" :campaign="$lead->campaign" />
</div></section></section>
</x-marketing-workspace>
@endsection

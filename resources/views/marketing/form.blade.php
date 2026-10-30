@extends('layouts.marketing')
@php $singular=['companies'=>'empresa','campaigns'=>'campaña','leads'=>'lead'][$kind]; $heading=($entity->exists?'Editar':($kind==='leads'?'Nuevo':'Nueva')).' '.$singular; $backUrl=$kind==='companies'?route('marketing.dashboard',['company_id'=>$entity->id??$scope['company_id'],'campaign_id'=>'all','tab'=>'general']):route('marketing.'.$kind.'.index',$scope); @endphp
@section('title',$heading)
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace :label="$heading">
    <x-slot:navigation>
        <a href="{{ $backUrl }}"><x-icon :name="$kind==='leads'?'users':($kind==='campaigns'?'campaign':'company')" />{{ $kind==='leads'?'Contactos':($kind==='campaigns'?'Campañas':'Información general') }}</a>
        <a class="is-active" href="#entity-form" aria-current="location"><x-icon name="edit" />{{ $heading }}</a>
    </x-slot:navigation>
    <x-slot:actions><a class="btn" href="{{ $backUrl }}">Volver</a></x-slot:actions>
    <x-slot:subnav><a href="#entity-form" aria-current="location"><x-icon name="info" />Datos {{ $kind==='leads'?'del contacto':($kind==='campaigns'?'de la campaña':'de la empresa') }}</a><a href="#entity-actions"><x-icon name="check" />Guardar cambios</a></x-slot:subnav>
    <section class="m-view">
<form id="entity-form" method="post" class="panel m-form-panel" action="{{ $entity->exists?route('marketing.'.$kind.'.update',$entity):route('marketing.'.$kind.'.store') }}">
@csrf @if($entity->exists) @method('put') @endif
<div class="m-form-grid">
@if($kind==='companies')
    <x-company-fields :entity="$entity" />
@else
    @if($kind==='campaigns')
        <x-campaign-fields :entity="$entity" :companies="$companies" />
    @else
    <x-field name="company_id" label="Empresa" type="select" :value="$entity->company_id" :options="[''=>'Selecciona una empresa']+$companies->pluck('name','id')->all()" required data-company-select />
        <div class="m-field"><label for="field-campaign_id">Campaña</label><select class="select" name="campaign_id" id="field-campaign_id" data-dependent-campaign><option value="">Sin campaña</option>@foreach(\App\Models\Campaign::orderBy('name')->get() as $option)<option data-company="{{ $option->company_id }}" value="{{ $option->id }}" @selected(old('campaign_id',$entity->campaign_id)==$option->id)>{{ $option->name }}</option>@endforeach</select></div>
        <x-field name="name" label="Nombre completo" :value="$entity->name" required maxlength="200" />
        <x-field name="phone" label="Teléfono" type="tel" :value="$entity->phone" maxlength="80" placeholder="+52 55 1234 5678" />
        <x-field name="email" label="Correo electrónico" type="email" :value="$entity->email" maxlength="255" />
        <x-field name="status" label="Estado" type="select" :value="$entity->status" :options="\App\Models\Lead::STATUSES" />
        <x-field name="source" label="Fuente" :value="$entity->source" maxlength="200" placeholder="Referido, formulario web, evento…" />
        <x-field name="assigned_to" label="Asesor asignado" type="select" :value="$entity->assigned_to" :options="[''=>'Sin asignar']+$advisors->pluck('name','id')->all()" />
        <x-field name="notes" label="Notas" type="textarea" :value="$entity->notes" full maxlength="10000" />
    @endif
@endif
</div><div class="m-form-actions" id="entity-actions"><a class="btn" href="{{ $backUrl }}">Cancelar</a><button class="btn primary" type="submit">Guardar {{ $singular }}</button></div>
</form></section>
</x-marketing-workspace>
@endsection

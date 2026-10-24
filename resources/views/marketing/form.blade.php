@extends('layouts.marketing')
@php $singular=['companies'=>'empresa','campaigns'=>'campaña','leads'=>'lead'][$kind]; $heading=($entity->exists?'Editar':($kind==='leads'?'Nuevo':'Nueva')).' '.$singular; @endphp
@section('title',$heading)
@section('content')
<section class="m-view"><div class="m-page-head"><div><h1>{{ $heading }}</h1><p class="muted">Registra los datos {{ $kind==='leads'?'comerciales y de seguimiento del contacto':'principales de la '.$singular }}.</p></div><a class="btn" href="{{ route('marketing.'.$kind.'.index',$scope) }}">Volver</a></div>
<form method="post" class="panel m-form-panel" action="{{ $entity->exists?route('marketing.'.$kind.'.update',$entity):route('marketing.'.$kind.'.store') }}">
@csrf @if($entity->exists) @method('put') @endif
<div class="m-form-grid">
@if($kind==='companies')
    <x-field name="name" label="Nombre de la empresa" :value="$entity->name" required maxlength="200" />
    <x-field name="industry" label="Industria" :value="$entity->industry" maxlength="200" />
    <x-field name="website" label="Sitio web" type="url" :value="$entity->website" placeholder="https://empresa.com" maxlength="255" />
    <x-field name="contact_name" label="Nombre de contacto" :value="$entity->contact_name" maxlength="200" />
    <x-field name="email" label="Correo de contacto" type="email" :value="$entity->email" maxlength="255" />
    <x-field name="phone" label="Teléfono" type="tel" :value="$entity->phone" maxlength="80" />
    <x-field name="status" label="Estado" type="select" :value="$entity->status" :options="\App\Models\Company::STATUSES" />
    <label class="m-check"><input type="hidden" name="is_favorite" value="0"><input type="checkbox" name="is_favorite" value="1" @checked(old('is_favorite',$entity->is_favorite))>Marcar como favorita</label>
@else
    <x-field name="company_id" label="Empresa" type="select" :value="$entity->company_id" :options="[''=>'Selecciona una empresa']+$companies->pluck('name','id')->all()" required data-company-select />
    @if($kind==='campaigns')
        <x-field name="name" label="Nombre de la campaña" :value="$entity->name" required maxlength="200" />
        <x-field name="channel" label="Canal principal" type="select" :value="$entity->channel" :options="[''=>'Selecciona un canal']+\App\Support\Marketing::CHANNELS" required hint="Después puedes vincular sus cuentas desde Configuraciones del panel general." />
        <x-field name="status" label="Estado" type="select" :value="$entity->status" :options="\App\Models\Campaign::STATUSES" />
        <x-field name="start_date" label="Fecha de inicio" type="date" :value="$entity->start_date?->format('Y-m-d')" />
        <x-field name="end_date" label="Fecha de fin" type="date" :value="$entity->end_date?->format('Y-m-d')" />
        <x-field name="budget" label="Presupuesto en MXN" type="number" :value="$entity->budget" min="0" max="999999999999.99" step="0.01" required />
        <x-field name="meta_ad_ids" label="IDs de anuncios de Meta" type="textarea" :value="implode(chr(10),$entity->meta_ad_ids??[])" full maxlength="5000" placeholder="Un ID por línea o separados por comas" hint="Opcional. Identifica la campaña del anuncio que originó una conversación de WhatsApp. No sincroniza anuncios ni resultados de Meta Ads." />
        <x-field name="objective" label="Objetivo de la campaña" type="textarea" :value="$entity->objective" full maxlength="3000" placeholder="Describe el propósito y los resultados que buscas." />
    @else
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
</div><div class="m-form-actions"><a class="btn" href="{{ route('marketing.'.$kind.'.index',$scope) }}">Cancelar</a><button class="btn primary" type="submit">Guardar {{ $singular }}</button></div>
</form></section>
@endsection

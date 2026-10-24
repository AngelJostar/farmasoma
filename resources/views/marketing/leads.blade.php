@extends('layouts.marketing')
@section('title','Leads')
@section('content')
@include('marketing.scope')
<section class="m-view"><div class="m-page-head"><div><h1>Leads</h1><p class="muted">Gestiona los contactos comerciales y da seguimiento a cada oportunidad.</p></div>@if(auth()->user()->canEditLeads())<a class="btn primary" href="{{ route('marketing.leads.create',$scope) }}"><x-icon name="plus" size="17" />Nuevo lead</a>@endif</div>
<x-stats :items="$stats" /><section class="panel m-panel"><div class="panel-head m-panel-head"><h2>Contactos comerciales</h2><span class="badge">{{ $items->total() }} leads</span></div>
@include('marketing.filters',['statuses'=>\App\Models\Lead::STATUSES,'advisorFilter'=>true,'placeholder'=>'Buscar por nombre, correo o teléfono…'])
<div class="table-wrap m-table-wrap"><table class="m-table"><thead><tr>@foreach(['Contacto','Empresa','Campaña','Estado','Fuente','Asesor','Acciones'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($items as $item)<tr><td><div class="m-cell-stack"><strong>{{ $item->name }}</strong><span class="muted small">{{ $item->email?:$item->phone }}</span></div></td><td>{{ $item->company->name }}</td><td>{{ $item->campaign?->name??'Sin campaña' }}</td><td><x-badge :status="$item->status" :labels="\App\Models\Lead::STATUSES" /></td><td>{{ $item->source??'—' }}</td><td>{{ $item->advisor?->name??'Sin asignar' }}</td><td><div class="m-row-actions"><a class="btn" href="{{ route('marketing.leads.show',$item) }}">Ver detalle</a>@if(auth()->user()->canEditLeads())<a class="btn" href="{{ route('marketing.leads.edit',$item) }}">Editar</a>@endif</div></td></tr>
@empty<tr><td colspan="7" class="m-table-empty">No hay leads con estos filtros.</td></tr>@endforelse
</tbody></table></div>{{ $items->links('pagination.simple') }}</section></section>
@endsection

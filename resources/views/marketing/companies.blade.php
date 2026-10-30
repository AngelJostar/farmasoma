@extends('layouts.marketing')
@section('title','Empresas')
@section('content')
@include('marketing.scope')
<section class="m-view"><div class="m-page-head"><div><h1>Empresas</h1><p class="muted">Administra las empresas y sus espacios de marketing.</p></div>@if(auth()->user()->canManage())<a class="btn primary" href="{{ route('marketing.companies.create',$scope) }}"><x-icon name="plus" size="17" />Nueva empresa</a>@endif</div>
<x-stats :items="$stats" />
<section class="panel m-panel"><div class="panel-head m-panel-head"><h2>Empresas registradas</h2><span class="badge">{{ $items->total() }} empresas</span></div>
@include('marketing.filters',['statuses'=>\App\Models\Company::STATUSES,'placeholder'=>'Buscar empresas…'])
<div class="table-wrap m-table-wrap"><table class="m-table"><thead><tr>@foreach(['Empresa','Industria','Campañas','Leads','Conversaciones','Estado','Acciones'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead><tbody>
@forelse($items as $item)<tr><td><div class="m-company-cell">@if(auth()->user()->canManage())<form method="post" action="{{ route('marketing.companies.favorite',$item) }}">@csrf @method('patch')<input type="hidden" name="is_favorite" value="{{ $item->is_favorite?0:1 }}"><button class="btn m-favorite {{ $item->is_favorite?'is-on':'' }}" type="submit" aria-label="Cambiar favorita {{ $item->name }}">{{ $item->is_favorite?'★':'☆' }}</button></form>@endif<div><strong>{{ $item->name }}</strong><span class="muted small">{{ $item->website?:$item->email?:'Sin contacto registrado' }}</span></div></div></td><td>{{ $item->industry??'—' }}</td><td>{{ $item->campaigns_count }}</td><td>{{ $item->leads_count }}</td><td>{{ $item->conversations_count }}</td><td><x-badge :status="$item->status" :labels="\App\Models\Company::STATUSES" /></td><td><div class="m-row-actions"><a class="btn" href="{{ route('marketing.campaigns.index',['company_id'=>$item->id,'campaign_id'=>'all']) }}">Campañas</a>@if(auth()->user()->canManage())<a class="btn" href="{{ route('marketing.companies.edit',$item) }}"><x-icon name="edit" size="15" />Editar</a><form method="post" action="{{ route('marketing.companies.toggle',$item) }}">@csrf @method('patch')<button class="btn" type="submit">{{ $item->status==='active'?'Desactivar':'Activar' }}</button></form>@endif</div></td></tr>
@empty<tr><td colspan="7" class="m-table-empty">No hay empresas con estos filtros.</td></tr>@endforelse
</tbody></table></div>{{ $items->links('pagination.simple') }}</section></section>
@endsection

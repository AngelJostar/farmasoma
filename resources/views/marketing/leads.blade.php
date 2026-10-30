@extends('layouts.marketing')
@section('title','Leads')
@section('content')
@php
    $leadStatus = request('status', '');
    $leadFilters = array_merge($scope, request()->only('q', 'assigned_to'));
    $followingUp = $leadStatus === 'seguimiento';
@endphp
<div class="marketing-dashboard">
    @include('marketing.scope', ['companyOnly' => true])
    <x-marketing-workspace label="Espacio de contactos comerciales">
        <x-slot:navigation>
            <a class="{{ !$followingUp ? 'is-active' : '' }}" href="{{ route('marketing.leads.index', $leadFilters) }}" @if(!$followingUp) aria-current="page" @endif><x-icon name="users" />Contactos</a>
            <a class="{{ $followingUp ? 'is-active' : '' }}" href="{{ route('marketing.leads.index', array_merge($leadFilters, ['status' => 'seguimiento'])) }}" @if($followingUp) aria-current="page" @endif><x-icon name="clock" />Seguimiento</a>
        </x-slot:navigation>
        <x-slot:actions>
            @if(auth()->user()->canEditLeads())
                <a class="btn primary" href="{{ route('marketing.leads.create', $scope) }}"><x-icon name="plus" size="17" />Nuevo lead</a>
            @endif
        </x-slot:actions>
        <x-slot:subnav>
            <a class="{{ $leadStatus === '' ? 'is-active' : '' }}" href="{{ route('marketing.leads.index', $leadFilters) }}" @if($leadStatus === '') aria-current="page" @endif>Todos</a>
            @foreach(\App\Models\Lead::STATUSES as $status => $label)
                <a class="{{ $leadStatus === $status ? 'is-active' : '' }}" href="{{ route('marketing.leads.index', array_merge($leadFilters, ['status' => $status])) }}" @if($leadStatus === $status) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </x-slot:subnav>
        <section class="m-view">
            @include('marketing.campaign-scope')
            <x-stats :items="$stats" />
            <section class="panel m-panel" id="lead-list" aria-labelledby="lead-list-title">
                <div class="panel-head m-panel-head"><h2 id="lead-list-title">Contactos comerciales</h2><span class="badge">{{ $items->total() }} leads</span></div>
                @include('marketing.filters', ['statuses' => \App\Models\Lead::STATUSES, 'advisorFilter' => true, 'placeholder' => 'Buscar por nombre, correo o teléfono…'])
                <div class="table-wrap m-table-wrap">
                    <table class="m-table">
                        <thead><tr>@foreach(['Contacto','Empresa','Campaña','Estado','Fuente','Asesor','Acciones'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse($items as $item)
                                <tr>
                                    <td><div class="m-cell-stack"><strong>{{ $item->name }}</strong><span class="muted small">{{ $item->email ?: $item->phone }}</span></div></td>
                                    <td>{{ $item->company->name }}</td>
                                    <td>{{ $item->campaign?->name ?? 'Sin campaña' }}</td>
                                    <td><x-badge :status="$item->status" :labels="\App\Models\Lead::STATUSES" /></td>
                                    <td>{{ $item->source ?? '—' }}</td>
                                    <td>{{ $item->advisor?->name ?? 'Sin asignar' }}</td>
                                    <td><div class="m-row-actions"><a class="btn" href="{{ route('marketing.leads.show', $item) }}">Ver detalle</a>@if(auth()->user()->canEditLeads())<a class="btn" href="{{ route('marketing.leads.edit', $item) }}">Editar</a>@endif</div></td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="m-table-empty">No hay leads con estos filtros.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $items->links('pagination.simple') }}
            </section>
        </section>
    </x-marketing-workspace>
</div>
@endsection

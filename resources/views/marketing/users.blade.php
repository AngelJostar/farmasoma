@extends('layouts.marketing')
@section('title','Usuarios')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Administración de usuarios">
    <x-slot:navigation>
        <a class="is-active" href="#users-team" aria-current="location"><x-icon name="users" />Equipo</a>
        <a href="#users-access"><x-icon name="shield" />Accesos</a>
    </x-slot:navigation>
    <x-slot:actions>
        @if(auth()->user()->role==='superadmin')
            <a class="btn primary" href="{{ route('marketing.users.create',$scope) }}"><x-icon name="plus" />Nuevo usuario</a>
        @endif
    </x-slot:actions>
    <x-slot:subnav>
        <a class="btn" href="#users-team"><x-icon name="users" />Ver usuarios</a>
        <a class="btn" href="#users-access"><x-icon name="shield" />Permisos</a>
    </x-slot:subnav>
    <section class="m-view">
        <p class="m-context-note">Las cuentas y sus permisos se aplican a todas las empresas del espacio.</p>
        <x-stats :items="$stats" />
        <section class="panel m-panel" id="users-team" aria-labelledby="users-team-title">
            <div class="panel-head m-panel-head"><h2 id="users-team-title">Equipo</h2></div>
            @include('marketing.filters',['placeholder'=>'Buscar usuarios…','roleFilter'=>true])
            <div class="table-wrap m-table-wrap">
                <table class="m-table">
                    <thead><tr>@foreach(['Nombre','Usuario','Correo','Rol','Acceso','Estado','Acciones'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr>
                                <td><div class="m-company-cell"><span class="m-avatar">{{ mb_strtoupper(mb_substr($item->name,0,1)) }}</span><div><strong>{{ $item->name }}</strong>@if($item->id===auth()->id())<span class="muted small">Tu cuenta</span>@endif</div></div></td>
                                <td>{{ $item->username }}</td>
                                <td>{{ $item->email }}</td>
                                <td><span class="badge {{ $item->role==='superadmin'?'purple':'blue' }}">{{ \App\Models\User::ROLES[$item->role]??$item->role }}</span></td>
                                <td>Todas las empresas</td>
                                <td><span class="badge {{ $item->active?'green':'' }}">{{ $item->active?'Activo':'Inactivo' }}</span></td>
                                <td>@if(auth()->user()->role==='superadmin')<a class="btn" href="{{ route('marketing.users.edit',array_merge($scope,['user'=>$item->id])) }}">Editar</a>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="7">No hay usuarios que coincidan con los filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $items->links('pagination.simple') }}
        </section>
        <section class="m-notice" id="users-access" aria-labelledby="users-access-title"><x-icon name="shield" /><div><h2 id="users-access-title">Administración de accesos</h2><p>Superadministradores y administradores gestionan el espacio. Los asesores editan leads y los usuarios de consulta pueden revisar la información. Solo un superadministrador puede modificar las cuentas. Estos permisos son generales y no cambian al seleccionar una empresa.</p></div></section>
    </section>
</x-marketing-workspace>
@endsection

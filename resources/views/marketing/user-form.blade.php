@extends('layouts.marketing')
@section('title',$entity->exists?'Editar usuario':'Nuevo usuario')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Datos y permisos del usuario">
    <x-slot:navigation>
        <a href="{{ route('marketing.users.index',$scope) }}#users-team"><x-icon name="users" />Equipo</a>
        <a class="is-active" href="#user-access" aria-current="location"><x-icon name="shield" />Accesos</a>
    </x-slot:navigation>
    <x-slot:actions>
        <button class="btn primary" type="submit" form="marketing-user-form">Guardar usuario</button>
    </x-slot:actions>
    <x-slot:subnav>
        <a class="btn" href="{{ route('marketing.users.index',$scope) }}"><x-icon name="users" />Ver usuarios</a>
        <a class="btn" href="#user-details"><x-icon name="edit" />Datos de acceso</a>
        <a class="btn" href="#user-access"><x-icon name="shield" />Permisos</a>
    </x-slot:subnav>
    <section class="m-view">
        <p class="m-context-note">La cuenta y sus permisos se aplican a todas las empresas del espacio.</p>
        <form class="panel m-form-panel" id="marketing-user-form" method="post" action="{{ $entity->exists?route('marketing.users.update',$entity):route('marketing.users.store') }}">
            @csrf @if($entity->exists) @method('put') @endif
            <section id="user-details" aria-labelledby="user-details-title">
                <h2 id="user-details-title">Datos de acceso</h2>
                <div class="m-form-grid">
                    <x-field name="name" label="Nombre" :value="$entity->name" required maxlength="200" />
                    <x-field name="username" label="Usuario" :value="$entity->username" required maxlength="160" />
                    <x-field name="email" label="Correo" type="email" :value="$entity->email" maxlength="255" />
                    <x-field name="password" label="Contraseña" type="password" :required="!$entity->exists" :minlength="\App\Models\User::MIN_PASSWORD_LENGTH" autocomplete="new-password" :hint="'Mínimo '.\App\Models\User::MIN_PASSWORD_LENGTH.' caracteres.'.($entity->exists?' Deja vacía para conservar la contraseña actual.':'')" />
                    <x-field name="password_confirmation" label="Repetir contraseña" type="password" autocomplete="new-password" />
                </div>
            </section>
            <section id="user-access" aria-labelledby="user-access-title">
                <h2 id="user-access-title">Permisos</h2>
                <p class="muted small">El rol y el estado controlan el acceso a todo el espacio. Solo un superadministrador puede modificarlos.</p>
                <div class="m-form-grid">
                    <x-field name="role" label="Rol" type="select" :value="$entity->role" :options="\App\Models\User::ROLES" required />
                    <x-field name="active" label="Estado" type="select" :value="(int)$entity->active" :options="[1=>'Activo',0=>'Inactivo']" />
                </div>
            </section>
            <div class="m-form-actions"><a class="btn" href="{{ route('marketing.users.index',$scope) }}">Cancelar</a><button class="btn primary" type="submit">Guardar usuario</button></div>
        </form>
    </section>
</x-marketing-workspace>
@endsection

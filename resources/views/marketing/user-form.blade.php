@extends('layouts.marketing')
@section('title',$entity->exists?'Editar usuario':'Nuevo usuario')
@section('content')
<section class="m-view"><div class="m-page-head"><div><h1>{{ $entity->exists?'Editar usuario':'Nuevo usuario' }}</h1><p class="muted">Datos de acceso y permisos del espacio.</p></div></div><form class="panel m-form-panel" method="post" action="{{ $entity->exists?route('marketing.users.update',$entity):route('marketing.users.store') }}">@csrf @if($entity->exists) @method('put') @endif<div class="m-form-grid">
<x-field name="name" label="Nombre" :value="$entity->name" required maxlength="200" />
<x-field name="username" label="Usuario" :value="$entity->username" required maxlength="160" />
<x-field name="email" label="Correo" type="email" :value="$entity->email" maxlength="255" />
<x-field name="role" label="Rol" type="select" :value="$entity->role" :options="\App\Models\User::ROLES" required />
<x-field name="password" label="Contraseña" type="password" :required="!$entity->exists" minlength="12" autocomplete="new-password" :hint="$entity->exists?'Deja vacía para conservar la contraseña actual.':'Mínimo 12 caracteres.'" />
<x-field name="password_confirmation" label="Repetir contraseña" type="password" autocomplete="new-password" />
<x-field name="active" label="Estado" type="select" :value="(int)$entity->active" :options="[1=>'Activo',0=>'Inactivo']" />
</div><div class="m-form-actions"><a class="btn" href="{{ route('marketing.users.index') }}">Cancelar</a><button class="btn primary" type="submit">Guardar usuario</button></div></form></section>
@endsection

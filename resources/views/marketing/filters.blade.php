<form class="m-filterbar" method="get">
    <input type="hidden" name="company_id" value="{{ $scope['company_id'] }}"><input type="hidden" name="campaign_id" value="{{ $scope['campaign_id'] }}">
    <div class="m-search-field"><span class="m-icon"><x-icon name="search" size="18" /></span><input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="{{ $placeholder??'Buscar…' }}" aria-label="Buscar"></div>
    @if(isset($statuses))<select class="select" name="status" aria-label="Estado"><option value="">Todos los estados</option>@foreach($statuses as $key=>$label)<option value="{{ $key }}" @selected(request('status')===$key)>{{ $label }}</option>@endforeach</select>@endif
    @if(isset($channelFilter))<select class="select" name="channel" aria-label="Canal"><option value="">Todos los canales</option>@foreach(\App\Support\Marketing::CHANNELS as $key=>$label)<option value="{{ $key }}" @selected(request('channel')===$key)>{{ $label }}</option>@endforeach</select>@endif
    @if(isset($advisorFilter))<select class="select" name="assigned_to" aria-label="Asesor"><option value="">Todos los asesores</option>@foreach($advisors as $advisor)<option value="{{ $advisor->id }}" @selected(request('assigned_to')==$advisor->id)>{{ $advisor->name }}</option>@endforeach</select>@endif
    @if(isset($roleFilter))<select class="select" name="role" aria-label="Rol"><option value="">Todos los roles</option>@foreach(\App\Models\User::ROLES as $key=>$label)<option value="{{ $key }}" @selected(request('role')===$key)>{{ $label }}</option>@endforeach</select>@endif
    <button class="btn" type="submit">Filtrar</button>
</form>

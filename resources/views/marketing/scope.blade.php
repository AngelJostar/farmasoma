@php $scopeRoute=request()->route()->getName(); $favoriteCompanies=$companies->where('is_favorite',true); @endphp
<section class="panel pad marketing-favorites-panel" aria-label="Selección de empresa">
    <div class="panel-head marketing-favorites-heading"><h2>Empresas favoritas</h2><span class="badge">{{ $favoriteCompanies->count() }}</span></div>
    <div class="marketing-company-carousel">
        <button class="carousel-button" type="button" data-scroll="-1" aria-label="Ver favoritas anteriores">‹</button>
        <div class="marketing-company-carousel-track">
            @if(auth()->user()->canManage())<a class="square-card marketing-favorite-card marketing-favorite-command" href="{{ route('marketing.companies.create') }}"><span class="metric-icon"><x-icon name="plus" /></span><strong>Nueva empresa</strong></a>@endif
            <a class="square-card marketing-favorite-card marketing-favorite-command {{ !$company?'active':'' }}" href="{{ route($scopeRoute,['company_id'=>'all','campaign_id'=>'all','tab'=>request('tab')]) }}"><span class="metric-icon"><x-icon name="grid" /></span><strong>Todas las empresas</strong></a>
            @foreach($favoriteCompanies as $favorite)
                <div class="marketing-favorite-card-wrap {{ $company?->id===$favorite->id?'active':'' }}">
                    <a class="square-card marketing-favorite-card" href="{{ route($scopeRoute,['company_id'=>$favorite->id,'campaign_id'=>'all','tab'=>request('tab')]) }}">@if($company?->id===$favorite->id)<span class="check"><x-icon name="check" /></span>@endif<span class="logo-circle">{{ mb_strtoupper(mb_substr($favorite->name,0,2)) }}</span><strong>{{ $favorite->name }}</strong><span class="status-dot {{ $favorite->status }}">{{ \App\Models\Company::STATUSES[$favorite->status]??$favorite->status }}</span><span class="muted small">{{ $favorite->campaigns_count }} campañas · {{ $favorite->leads_count }} leads</span></a>
                    @if(auth()->user()->canManage())<form method="post" action="{{ route('marketing.companies.favorite',$favorite) }}">@csrf @method('patch')<input type="hidden" name="is_favorite" value="0"><button class="marketing-favorite-star" type="submit" aria-label="Quitar {{ $favorite->name }} de favoritas"><x-icon name="star" size="16" /></button></form>@endif
                </div>
            @endforeach
            @if($favoriteCompanies->isEmpty())<span class="marketing-favorite-empty">Marca una empresa como favorita para verla aquí.</span>@endif
        </div>
        <button class="carousel-button" type="button" data-scroll="1" aria-label="Ver favoritas siguientes">›</button>
    </div>
    <form class="marketing-company-picker" method="get" action="{{ route($scopeRoute) }}"><input type="hidden" name="campaign_id" value="all"><input type="hidden" name="tab" value="{{ request('tab','channels') }}"><label for="marketing-company-select">Empresa</label><select class="select" id="marketing-company-select" name="company_id"><option value="all">Todas las empresas</option>@foreach($companies as $option)<option value="{{ $option->id }}" @selected($company?->id===$option->id)>{{ $option->name }}</option>@endforeach</select><button class="btn" type="submit">Aplicar</button></form>
</section>
@if(!in_array($scopeRoute,['marketing.companies.index','marketing.users.index','marketing.settings']) && ($scopeRoute!=='marketing.dashboard'||request('tab')==='summary'))
<section class="panel pad campaign-selector" aria-label="Selección de campaña"><h2>Campañas de {{ $company?->name??'todas las empresas' }}</h2><div class="card-row">
    @if(auth()->user()->canManage())<a class="square-card" href="{{ route('marketing.campaigns.create',$scope) }}"><span class="metric-icon"><x-icon name="plus" /></span><strong>Nueva campaña</strong></a>@endif
    <a class="square-card {{ !$campaign?'active':'' }}" href="{{ route($scopeRoute,array_merge($scope,['campaign_id'=>'all','tab'=>request('tab')])) }}"><span class="metric-icon"><x-icon name="grid" /></span><strong>Todas las campañas</strong></a>
    @foreach($campaigns as $option)<a class="square-card {{ $campaign?->id===$option->id?'active':'' }}" href="{{ route($scopeRoute,['company_id'=>$option->company_id,'campaign_id'=>$option->id,'tab'=>request('tab')]) }}"><span class="metric-icon"><x-icon name="campaign" /></span><strong>{{ $option->name }}</strong><span class="muted small">{{ \App\Models\Campaign::STATUSES[$option->status]??$option->status }}</span></a>@endforeach
</div></section>
@endif

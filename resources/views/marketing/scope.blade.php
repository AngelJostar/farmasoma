@php
    $scopeRoute=match(true){
    request()->routeIs('marketing.companies.create','marketing.companies.edit','marketing.facebook.*','marketing.instagram.*')=>'marketing.dashboard',
    request()->routeIs('marketing.campaigns.create','marketing.campaigns.edit')=>'marketing.campaigns.index',
    request()->routeIs('marketing.leads.create','marketing.leads.edit','marketing.leads.show')=>'marketing.leads.index',
    request()->routeIs('marketing.users.create','marketing.users.edit')=>'marketing.users.index',
    default=>request()->route()->getName()
};
    $favoriteCompanies=$companies->where('is_favorite',true);
    $unifiedScope=request()->routeIs('marketing.dashboard','marketing.conversations','marketing.campaigns.*','marketing.leads.*','marketing.reports','marketing.users.*','marketing.settings','marketing.companies.edit','marketing.facebook.*','marketing.instagram.*');
    $favoritesToggle=$unifiedScope;
    $carouselCompanies=$favoritesToggle?$companies:$favoriteCompanies;
@endphp
<section class="panel pad marketing-favorites-panel" aria-label="Selección de empresa">
    @unless($unifiedScope)
    <div class="panel-head marketing-favorites-heading"><h2>Empresas favoritas</h2><span class="badge">{{ $favoriteCompanies->count() }}</span></div>
    @endunless
    <div class="marketing-company-carousel">
        <button class="carousel-button" type="button" data-scroll="-1" aria-label="Ver empresas anteriores">‹</button>
        <div class="marketing-company-carousel-track" @if($favoritesToggle) id="campaign-company-carousel" @endif>
            @if(request()->routeIs('marketing.dashboard') && auth()->user()->canManage())<a class="square-card marketing-favorite-card marketing-favorite-command" href="{{ route('marketing.companies.create',$scope) }}" data-dialog-open="company-create" aria-haspopup="dialog"><span class="metric-icon"><x-icon name="plus" /></span><strong>Nueva empresa</strong></a>@endif
            <a class="square-card marketing-favorite-card marketing-favorite-command {{ !$company?'active':'' }}" href="{{ route($scopeRoute,['company_id'=>'all','campaign_id'=>'all','tab'=>request('tab')]) }}"><span class="metric-icon"><x-icon name="grid" /></span><strong>Todas las empresas</strong></a>
            @if($favoritesToggle)<button class="square-card marketing-favorite-card marketing-favorite-command marketing-favorites-toggle" type="button" data-company-favorites-toggle aria-pressed="false" aria-controls="campaign-company-carousel"><span class="metric-icon"><x-icon name="star" /></span><strong>Favoritas</strong></button>@endif
            @foreach($carouselCompanies as $favorite)
                <div class="marketing-favorite-card-wrap {{ $company?->id===$favorite->id?'active':'' }}" data-company-favorite-card data-is-favorite="{{ $favorite->is_favorite?'1':'0' }}">
                    <a class="square-card marketing-favorite-card" href="{{ route($scopeRoute,['company_id'=>$favorite->id,'campaign_id'=>'all','tab'=>request('tab')]) }}">@if($company?->id===$favorite->id)<span class="check"><x-icon name="check" /></span>@endif<span class="logo-circle">{{ mb_strtoupper(mb_substr($favorite->name,0,2)) }}</span><strong>{{ $favorite->name }}</strong><span class="status-dot {{ $favorite->status }}">{{ \App\Models\Company::STATUSES[$favorite->status]??$favorite->status }}</span><span class="muted small">{{ $favorite->campaigns_count }} campañas · {{ $favorite->leads_count }} leads</span></a>
                    @if(auth()->user()->canManage())<form method="post" action="{{ route('marketing.companies.favorite',$favorite) }}">@csrf @method('patch')<input type="hidden" name="is_favorite" value="{{ $favorite->is_favorite?'0':'1' }}"><button class="marketing-favorite-star" type="submit" aria-label="{{ $favorite->is_favorite?'Quitar':'Agregar' }} {{ $favorite->name }} {{ $favorite->is_favorite?'de':'a' }} favoritas"><x-icon name="star" size="16" /></button></form>@endif
                </div>
            @endforeach
            @if($favoritesToggle)
                <span class="marketing-favorite-empty" data-company-favorites-empty hidden>No hay empresas favoritas.</span>
                @if($companies->isEmpty())<span class="marketing-favorite-empty">Todavía no hay empresas.</span>@endif
            @elseif($favoriteCompanies->isEmpty())<span class="marketing-favorite-empty">Marca una empresa como favorita para verla aquí.</span>@endif
        </div>
        <button class="carousel-button" type="button" data-scroll="1" aria-label="Ver empresas siguientes">›</button>
    </div>
    @unless($unifiedScope)
    <form class="marketing-company-picker" method="get" action="{{ route($scopeRoute) }}"><input type="hidden" name="campaign_id" value="all"><input type="hidden" name="tab" value="{{ request('tab','channels') }}"><label for="marketing-company-select">Empresa</label><select class="select" id="marketing-company-select" name="company_id"><option value="all">Todas las empresas</option>@foreach($companies as $option)<option value="{{ $option->id }}" @selected($company?->id===$option->id)>{{ $option->name }}</option>@endforeach</select><button class="btn" type="submit">Aplicar</button></form>
    @endunless
</section>
@unless($companyOnly??false) @include('marketing.campaign-scope') @endunless

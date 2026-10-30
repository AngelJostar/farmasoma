@php $scopeRoute=match(true){
    request()->routeIs('marketing.companies.create','marketing.companies.edit')=>'marketing.dashboard',
    request()->routeIs('marketing.campaigns.create','marketing.campaigns.edit')=>'marketing.campaigns.index',
    request()->routeIs('marketing.leads.create','marketing.leads.edit','marketing.leads.show')=>'marketing.leads.index',
    request()->routeIs('marketing.users.create','marketing.users.edit')=>'marketing.users.index',
    default=>request()->route()->getName()
}; @endphp
@if(!in_array($scopeRoute,['marketing.dashboard','marketing.companies.index','marketing.users.index','marketing.settings']))
<section id="campaign-scope" class="panel pad campaign-selector" aria-label="Selección de campaña"><h2>{{ request()->routeIs('marketing.campaigns.history')?'Campañas terminadas de':'Campañas de' }} {{ $company?->name??'todas las empresas' }}</h2><div class="card-row">
    @if(!request()->routeIs('marketing.conversations','marketing.leads.*','marketing.campaigns.*','marketing.reports') && auth()->user()->canManage())<a class="square-card" href="{{ route('marketing.campaigns.create',$scope) }}" data-dialog-open="campaign-create" aria-haspopup="dialog"><span class="metric-icon"><x-icon name="plus" /></span><strong>Nueva campaña</strong></a>@endif
    <a class="square-card {{ !$campaign?'active':'' }}" href="{{ route($scopeRoute,array_merge($scope,request()->only('tab','q','status','channel','assigned_to','from','to'),['campaign_id'=>'all'])) }}"><span class="metric-icon"><x-icon name="grid" /></span><strong>Todas las campañas</strong></a>
    @foreach($campaigns as $option)<a class="square-card m-campaign-card {{ $campaign?->id===$option->id?'active':'' }}" data-campaign-status="{{ $option->status }}" href="{{ route($scopeRoute,array_merge(request()->only('tab','q','status','channel','assigned_to','from','to'),['company_id'=>$option->company_id,'campaign_id'=>$option->id])) }}" @if($campaign?->id===$option->id) aria-current="true" @endif><span class="metric-icon"><x-icon name="campaign" /></span><strong>{{ $option->name }}</strong><span class="m-campaign-status" data-campaign-status="{{ $option->status }}">{{ \App\Models\Campaign::STATUSES[$option->status]??$option->status }}</span></a>@endforeach
</div>
    @isset($campaignActions) @include($campaignActions) @endisset
</section>
@endif

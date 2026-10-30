@extends('layouts.marketing')
@section('title',($history??false)?'Historial de campañas':'Campañas')
@section('content')
@php
    $history=$history??false;
    $campaignNavigation=['company_id'=>$company?->id??'all','campaign_id'=>'all'];
    $campaignStatuses=$history?['ended'=>\App\Models\Campaign::STATUSES['ended']]:array_diff_key(\App\Models\Campaign::STATUSES,['ended'=>true]);
@endphp
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Campañas">
    <x-slot:navigation>
        <a class="{{ !$history?'is-active':'' }}" href="{{ route('marketing.campaigns.index',$campaignNavigation) }}" @if(!$history) aria-current="page" @endif><x-icon name="campaign" size="16" />Campañas</a>
        <a class="{{ $history?'is-active':'' }}" href="{{ route('marketing.campaigns.history',$campaignNavigation) }}" @if($history) aria-current="page" @endif><x-icon name="clock" size="16" />Historial<span class="m-campaign-history-count">{{ $historyCount??0 }}</span></a>
    </x-slot:navigation>
    <x-slot:actions>
        @if(!$history&&auth()->user()->canManage())<a class="btn primary" href="{{ route('marketing.campaigns.create',$scope) }}" data-dialog-open="campaign-create" aria-haspopup="dialog"><x-icon name="plus" size="17" />Nueva campaña</a>@endif
    </x-slot:actions>
    <x-slot:subnav>
        <a href="#campaign-summary"><x-icon name="summary" size="15" />Resumen</a>
        <a href="#campaign-list"><x-icon name="campaign" size="15" />{{ $history?'Campañas terminadas':'Lista de campañas' }}</a>
    </x-slot:subnav>
    <div class="m-view m-campaigns-view">
    @include('marketing.campaign-scope')
    <div id="campaign-summary"><x-stats :items="$stats" /></div>
    <section class="panel m-panel" id="campaign-list"><div class="panel-head m-panel-head"><h2>{{ $history?'Campañas terminadas':'Lista de campañas' }}</h2><span class="badge">{{ $items->total() }} campañas</span></div>
        @include('marketing.filters',['statuses'=>$campaignStatuses,'channelFilter'=>true,'placeholder'=>$history?'Buscar campañas terminadas…':'Buscar campañas…'])
        <div class="table-wrap m-table-wrap"><table class="m-table"><thead><tr>@foreach(['Campaña','Empresa','Canales','Presupuesto','Estado','Leads','Fechas','Acciones'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead><tbody>
        @forelse($items as $item)
            <tr>
                <td><div class="m-cell-stack"><strong>{{ $item->name }}</strong><span class="muted small m-cell-note">{{ $item->objective?:'Sin objetivo registrado' }}</span>@if(count($item->meta_ad_ids??[]))<span class="badge purple">{{ count($item->meta_ad_ids) }} IDs de anuncios</span>@endif</div></td>
                <td>{{ $item->company->name }}</td>
                <td><div class="m-row-actions">@foreach(array_unique(array_filter(array_merge([$item->channel],$item->channels??[]))) as $key)<span class="badge blue">{{ \App\Support\Marketing::CHANNELS[$key]??$key }}</span>@endforeach</div></td>
                <td>${{ number_format($item->budget,2) }}</td>
                <td><span class="m-campaign-status" data-campaign-status="{{ $item->status }}">{{ \App\Models\Campaign::STATUSES[$item->status]??$item->status }}</span></td>
                <td>{{ $item->leads_count }}</td>
                <td><div class="m-cell-stack small"><span>Inicio: {{ $item->start_date?->format('d/m/Y')??'—' }}</span><span class="muted">Fin: {{ $item->end_date?->format('d/m/Y')??'—' }}</span></div></td>
                <td><div class="m-row-actions m-campaign-row-actions">
                    <a class="btn" href="{{ route('marketing.leads.index',['company_id'=>$item->company_id,'campaign_id'=>$item->id]) }}">Leads</a>
                    <a class="btn" href="{{ route('marketing.conversations',['company_id'=>$item->company_id,'campaign_id'=>$item->id]) }}">Conversaciones</a>
                    @if(!$history&&$item->status!=='ended'&&auth()->user()->canManage())
                        <a class="btn" href="{{ route('marketing.campaigns.edit',$item) }}">Editar</a>
                        <form method="post" action="{{ route('marketing.campaigns.toggle',$item) }}">@csrf @method('patch')<button class="btn" type="submit">{{ $item->status==='active'?'Pausar':'Activar' }}</button></form>
                        <button class="btn m-campaign-finish" type="button" data-dialog-open="campaign-finish-{{ $item->id }}" aria-haspopup="dialog" aria-controls="campaign-finish-{{ $item->id }}">Terminar campaña</button>
                    @endif
                </div></td>
            </tr>
        @empty<tr><td colspan="8" class="m-table-empty">{{ $history?'No hay campañas terminadas con estos filtros.':'Todavía no hay campañas con estos filtros.' }}</td></tr>@endforelse
        </tbody></table></div>{{ $items->links('pagination.simple') }}
    </section>
    @if($items->isEmpty()&&!$history)<div class="m-notice"><x-icon name="campaign" /><div><strong>Tu próxima campaña empieza aquí</strong><p>Registra el objetivo, canal, fechas y presupuesto. La publicación en redes se habilitará cuando conectemos las cuentas.</p></div></div>@endif
    </div>
</x-marketing-workspace>
@if(!$history&&auth()->user()->canManage())
    @foreach($items as $item)
        @if($item->status!=='ended')
        <dialog class="marketing-create-dialog m-campaign-finish-dialog" id="campaign-finish-{{ $item->id }}" aria-labelledby="campaign-finish-title-{{ $item->id }}" aria-describedby="campaign-finish-description-{{ $item->id }}">
            <div class="m-view"><header class="marketing-create-heading"><div><h2 id="campaign-finish-title-{{ $item->id }}">Terminar campaña</h2><p class="muted">{{ $item->name }}</p></div><button class="btn" type="button" data-dialog-close aria-label="Cerrar confirmación"><x-icon name="close" /></button></header>
                <p id="campaign-finish-description-{{ $item->id }}">La campaña dejará de responder automáticamente y pasará al historial. Sus leads, conversaciones y resultados se conservarán.</p>
                <form method="post" action="{{ route('marketing.campaigns.finish',$item) }}">@csrf @method('patch')<div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn m-campaign-finish-confirm" type="submit">Terminar campaña</button></div></form>
            </div>
        </dialog>
        @endif
    @endforeach
@endif
@endsection

@extends('layouts.marketing')
@section('title','Reportes')
@section('content')
<div class="marketing-dashboard">
    @include('marketing.scope', ['companyOnly' => true])
    <x-marketing-workspace label="Espacio de reportes de marketing">
        <x-slot:navigation>
            <a class="is-active" href="#report-summary" aria-current="location"><x-icon name="summary" />Resumen</a>
            <a href="#campaign-performance"><x-icon name="report" />Rendimiento</a>
        </x-slot:navigation>
        <x-slot:actions>
            <a class="btn" href="{{ route('marketing.reports.export', array_merge($scope, request()->only('from', 'to'))) }}"><x-icon name="download" />Exportar CSV</a>
        </x-slot:actions>
        <x-slot:subnav>
            <a href="#report-period">Periodo</a>
            <a href="#report-states">Estados</a>
            <a href="#report-companies">Empresas</a>
        </x-slot:subnav>
        <section class="m-view" id="report-summary">
            @include('marketing.campaign-scope')
            <section class="panel m-panel" id="report-period" aria-label="Periodo del reporte">
                <form class="m-filterbar" method="get" action="{{ route('marketing.reports') }}">
                    <input type="hidden" name="company_id" value="{{ $scope['company_id'] }}">
                    <input type="hidden" name="campaign_id" value="{{ $scope['campaign_id'] }}">
                    <x-field name="from" label="Desde" type="date" :value="request('from')" />
                    <x-field name="to" label="Hasta" type="date" :value="request('to')" />
                    <button class="btn" type="submit">Aplicar fechas</button>
                    <a class="btn" href="{{ route('marketing.reports', $scope) }}">Limpiar fechas</a>
                </form>
            </section>
            <x-stats :items="$stats" />
            <div class="m-two-column">
                <section class="panel m-panel" id="report-states" aria-labelledby="report-states-title">
                    <div class="panel-head m-panel-head"><h2 id="report-states-title">Leads por estado</h2></div>
                    <div class="m-panel-body">
                        @foreach(\App\Models\Lead::STATUSES as $key => $label)
                            <div class="detail-row m-detail-row"><span>{{ $label }}</span><strong>{{ $leads->where('status', $key)->count() }}</strong></div>
                        @endforeach
                    </div>
                </section>
                <section class="panel m-panel" id="report-companies" aria-labelledby="report-companies-title">
                    <div class="panel-head m-panel-head"><h2 id="report-companies-title">Leads por empresa</h2></div>
                    <div class="m-panel-body">
                        @foreach($companies->when($company, fn ($list, $c) => $list->where('id', $c->id)) as $item)
                            <div class="detail-row m-detail-row"><span>{{ $item->name }}</span><strong>{{ $leads->where('company_id', $item->id)->count() }}</strong></div>
                        @endforeach
                    </div>
                </section>
            </div>
            <section class="panel m-panel" id="campaign-performance" aria-labelledby="campaign-performance-title">
                <div class="panel-head m-panel-head"><h2 id="campaign-performance-title">Rendimiento por campaña</h2></div>
                <div class="table-wrap m-table-wrap">
                    <table class="m-table">
                        <thead><tr>@foreach(['Campaña','Empresa','Canal','Leads','Conversaciones','Convertidos','Tasa de conversión','Presupuesto MXN'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse($rows->sortByDesc('leads') as $row)
                                <tr>@foreach($row as $key => $value)<td>{{ $key === 'budget' ? '$'.number_format($value, 2) : $value }}</td>@endforeach</tr>
                            @empty
                                <tr><td colspan="8" class="m-table-empty">Registra una campaña para ver su rendimiento.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            <div class="m-notice"><x-icon name="info" /><div><strong>Cómo se calculan estos indicadores</strong><p>La conversión es la proporción de leads marcados como convertidos. Las fechas filtran el registro de leads y conversaciones; el presupuesto corresponde a las campañas seleccionadas. Una conversación puede aparecer en varias campañas si tiene mensajes atribuidos a distintos anuncios. La inversión real, ventas y ROAS requieren datos de las plataformas.</p></div></div>
        </section>
    </x-marketing-workspace>
</div>
@endsection

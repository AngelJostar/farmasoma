<section class="marketing-dashboard-content m-view marketing-reports-summary" aria-labelledby="dashboard-report-title">
    <header class="marketing-report-heading">
        <div><h2 id="dashboard-report-title">Resumen de reportes</h2><p>Desempeño de {{ $company?->name ?? 'todas las empresas' }} con los datos registrados.</p></div>
        <a class="btn" href="{{ route('marketing.reports.export',array_merge($scope,request()->only('from','to'))) }}"><x-icon name="download" />Exportar CSV</a>
    </header>
    <form class="marketing-report-filters" method="get" action="{{ route('marketing.dashboard') }}" aria-label="Filtrar resumen de reportes">
        <input type="hidden" name="company_id" value="{{ $scope['company_id'] }}">
        <input type="hidden" name="campaign_id" value="{{ $scope['campaign_id'] }}">
        <input type="hidden" name="tab" value="reports">
        <x-field name="from" label="Desde" type="date" :value="request('from')" :use-old="false" />
        <x-field name="to" label="Hasta" type="date" :value="request('to')" :use-old="false" />
        <button class="btn" type="submit">Aplicar fechas</button>
        <a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['tab'=>'reports'])) }}">Limpiar fechas</a>
    </form>
    <x-stats :items="$stats" />
    <div class="marketing-overview-grid">
        <section class="panel pad" aria-labelledby="dashboard-report-stages"><h2 id="dashboard-report-stages">Leads por estado</h2>
            @foreach(\App\Models\Lead::STATUSES as $key=>$label)
            <div class="detail-row"><span>{{ $label }}</span><strong>{{ $leads->where('status',$key)->count() }}</strong></div>
            <progress class="marketing-lead-progress" max="{{ max(1,$leads->count()) }}" value="{{ $leads->where('status',$key)->count() }}" aria-label="{{ $label }}"></progress>
            @endforeach
        </section>
        <section class="panel pad" aria-labelledby="dashboard-report-companies"><h2 id="dashboard-report-companies">Leads por empresa</h2>
            @forelse($companies->when($company,fn ($list,$c)=>$list->where('id',$c->id)) as $item)
            <div class="detail-row"><span>{{ $item->name }}</span><strong>{{ $leads->where('company_id',$item->id)->count() }}</strong></div>
            <progress class="marketing-lead-progress" max="{{ max(1,$leads->count()) }}" value="{{ $leads->where('company_id',$item->id)->count() }}" aria-label="Leads de {{ $item->name }}"></progress>
            @empty<div class="marketing-dashboard-empty"><x-icon name="company" /><span>Todavía no hay empresas registradas.</span></div>@endforelse
        </section>
    </div>
    <section class="panel m-panel" aria-labelledby="dashboard-report-campaigns">
        <header class="panel-head m-panel-head"><h2 id="dashboard-report-campaigns">Rendimiento por campaña</h2></header>
        <div class="table-wrap m-table-wrap"><table class="m-table"><thead><tr>
            @foreach(['Campaña','Empresa','Canal','Leads','Conversaciones','Convertidos','Tasa de conversión'] as $label)<th scope="col">{{ $label }}</th>@endforeach
        </tr></thead><tbody>
            @forelse($rows->sortByDesc('leads') as $row)
            <tr>@foreach(['campaign','company','channel','leads','conversations','converted','rate'] as $key)<td>{{ $row[$key] }}</td>@endforeach</tr>
            @empty<tr><td colspan="7" class="m-table-empty">Aún no hay datos para esta selección.</td></tr>@endforelse
        </tbody></table></div>
    </section>
    <button class="btn marketing-report-help" type="button" data-dialog-open="dashboard-report-help" aria-haspopup="dialog"><x-icon name="info" />Cómo se calculan los indicadores</button>
    <dialog class="marketing-channel-dialog" id="dashboard-report-help" aria-labelledby="dashboard-report-help-title">
        <div class="marketing-dialog-heading"><h2 id="dashboard-report-help-title">Cómo se calculan los indicadores</h2><button type="button" aria-label="Cerrar explicación" data-dialog-close><x-icon name="close" /></button></div>
        <p>La conversión es la proporción de leads marcados como convertidos. Las fechas filtran el registro de leads y conversaciones. Una conversación puede aparecer en varias campañas si tiene mensajes atribuidos a distintos anuncios.</p>
        <div class="marketing-dialog-actions"><button class="btn" type="button" data-dialog-close>Cerrar</button></div>
    </dialog>
</section>

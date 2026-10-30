<section class="marketing-dashboard-content marketing-company-info" aria-labelledby="company-info-title">
    <header class="marketing-company-info-heading">
        <div><h2 id="company-info-title">Información general</h2><p>{{ $company ? 'Datos de '.$company->name : 'Consulta los datos de la empresa seleccionada.' }}</p></div>
        @if($company && auth()->user()->canManage())
        <a class="btn" href="{{ route('marketing.companies.edit',array_merge(['company'=>$company->id],$scope)) }}"><x-icon name="edit" />Editar información</a>
        @endif
    </header>
    @if($company)
    @php $website=\App\Support\Marketing::safeUrl($company->website); @endphp
    <div class="marketing-company-info-grid">
        <section class="marketing-company-info-card" aria-labelledby="company-details-title">
            <h3 id="company-details-title"><x-icon name="company" />Datos de la empresa</h3>
            <dl class="marketing-company-info-details">
                <div><dt>Nombre de la empresa</dt><dd>{{ $company->name }}</dd></div>
                @if(filled($company->legal_name))<div><dt>Razón social</dt><dd>{{ $company->legal_name }}</dd></div>@endif
                <div><dt>Industria</dt><dd>{{ $company->industry ?: 'Sin registrar' }}</dd></div>
                <div><dt>Sitio web</dt><dd>@if($website)<a href="{{ $website }}" target="_blank" rel="noopener noreferrer" aria-label="Sitio web de {{ $company->name }} (abre en otra pestaña)">{{ $company->website }} <span aria-hidden="true">↗</span></a>@else{{ $company->website ?: 'Sin registrar' }}@endif</dd></div>
                @if(filled($company->address))<div><dt>Domicilio</dt><dd>{{ $company->address }}</dd></div>@endif
                <div><dt>Estado</dt><dd><x-badge :status="$company->status" :labels="\App\Models\Company::STATUSES" /></dd></div>
                <div><dt>Empresa favorita</dt><dd>{{ $company->is_favorite ? 'Sí' : 'No' }}</dd></div>
            </dl>
        </section>
        <section class="marketing-company-info-card" aria-labelledby="company-contact-title">
            <h3 id="company-contact-title"><x-icon name="users" />Datos de contacto</h3>
            <dl class="marketing-company-info-details">
                <div><dt>Nombre de contacto</dt><dd>{{ $company->contact_name ?: 'Sin registrar' }}</dd></div>
                <div><dt>Correo electrónico</dt><dd>{{ $company->email ?: $company->contact_email ?: 'Sin registrar' }}</dd></div>
                <div><dt>Teléfono</dt><dd>{{ $company->phone ?: $company->contact_phone ?: 'Sin registrar' }}</dd></div>
            </dl>
        </section>
        @if(filled($company->notes))
        <section class="marketing-company-info-card marketing-company-info-notes" aria-labelledby="company-notes-title"><h3 id="company-notes-title">Notas</h3><p>{{ $company->notes }}</p></section>
        @endif
    </div>
    @else
    <div class="marketing-company-info-empty"><x-icon name="company" size="28" /><h3>Selecciona una empresa</h3><p>Elige una empresa en el selector superior para consultar su información general.</p></div>
    @endif
</section>

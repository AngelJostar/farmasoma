<dialog class="marketing-create-dialog" id="company-create" aria-labelledby="company-create-title" aria-describedby="company-create-description" @if(request()->routeIs('marketing.dashboard') && request('create_company')==='1') data-dialog-auto-open @endif>
    <div class="m-view">
        <header class="marketing-create-heading">
            <div><h2 id="company-create-title">Nueva empresa</h2><p class="muted" id="company-create-description">Registra los datos principales de la empresa.</p></div>
            <button class="btn" type="button" data-dialog-close aria-label="Cerrar nueva empresa"><x-icon name="close" /></button>
        </header>
        <form method="post" action="{{ route('marketing.companies.store') }}" data-create-form="company">
            @csrf
            <div class="native-errors" data-create-errors role="alert" tabindex="-1" hidden></div>
            <div class="m-form-grid">
                <x-company-fields :entity="new \App\Models\Company(['status'=>'active'])" id-prefix="new-company" :use-old="request()->routeIs('marketing.dashboard') && request('create_company')==='1'" />
            </div>
            <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit">Guardar empresa</button></div>
        </form>
    </div>
</dialog>

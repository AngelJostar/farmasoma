<dialog class="marketing-create-dialog campaign-create-dialog" id="campaign-create" aria-labelledby="campaign-create-title" aria-describedby="campaign-create-description" @if(request()->routeIs('marketing.campaigns.create')) data-dialog-auto-open @endif>
    <div class="m-view">
        <header class="marketing-create-heading">
            <div><h2 id="campaign-create-title">Nueva campaña</h2><p class="muted" id="campaign-create-description">Registra los datos principales de la campaña.</p></div>
            <button class="btn" type="button" data-dialog-close aria-label="Cerrar nueva campaña"><x-icon name="close" /></button>
        </header>
        <form method="post" action="{{ route('marketing.campaigns.store') }}" data-create-form="campaign">
            @csrf
            <div class="native-errors" data-create-errors role="alert" tabindex="-1" hidden></div>
            <div class="m-form-grid">
                <x-campaign-fields :entity="new \App\Models\Campaign(['status'=>'draft','company_id'=>$company?->id,'budget'=>0])" :companies="$companies" id-prefix="new-campaign" :use-old="request()->routeIs('marketing.campaigns.create')" />
            </div>
            <div class="m-form-actions"><button class="btn" type="button" data-dialog-close>Cancelar</button><button class="btn primary" type="submit">Guardar campaña</button></div>
        </form>
    </div>
</dialog>

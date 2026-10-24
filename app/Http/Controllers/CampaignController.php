<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Lead;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $context = Marketing::scope($request);
        $base = Campaign::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->whereKey($c->id));
        $stats = ['Presupuesto registrado' => '$'.number_format((clone $base)->sum('budget'), 2), 'Campañas activas' => (clone $base)->where('status', 'active')->count(), 'Leads' => Lead::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id))->count(), 'Conversaciones' => Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->forCampaign($context['campaign']?->id)->count()];
        $items = $base->with('company')->withCount('leads')->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('q').'%')->orWhere('objective', 'like', '%'.$request->input('q').'%')->orWhere('meta_ad_ids', 'like', '%'.$request->input('q').'%')))->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))->when($request->filled('channel'), fn ($q) => $q->where(fn ($s) => $s->where('channel', $request->input('channel'))->orWhereJsonContains('channels', $request->input('channel'))))->orderBy('name')->paginate(20)->withQueryString();

        return view('marketing.campaigns', $context + compact('items', 'stats'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canManage(), 403);
        $context = Marketing::scope($request);

        return view('marketing.form', $context + ['entity' => new Campaign(['status' => 'draft', 'company_id' => $context['company']?->id, 'budget' => 0]), 'kind' => 'campaigns']);
    }

    public function edit(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);

        return view('marketing.form', Marketing::scope($request) + ['entity' => $campaign, 'kind' => 'campaigns']);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Campaign);
    }

    public function update(Request $request, Campaign $campaign)
    {
        return $this->save($request, $campaign);
    }

    private function save(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);
        $raw = $request->input('meta_ad_ids', '');
        if (is_string($raw)) {
            $request->merge(['meta_ad_ids' => array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $raw)))))]);
        }
        $data = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id'], 'name' => ['required', 'string', 'max:200'], 'channel' => ['required', Rule::in(array_keys(Marketing::CHANNELS))], 'status' => ['required', Rule::in(array_keys(Campaign::STATUSES))], 'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date', $request->filled('start_date') ? 'after_or_equal:start_date' : 'nullable'], 'budget' => ['required', 'numeric', 'min:0', 'max:999999999999.99'], 'objective' => ['nullable', 'string', 'max:3000'], 'meta_ad_ids' => ['nullable', 'array', 'max:100'], 'meta_ad_ids.*' => ['required', 'string', 'regex:/^[0-9]{1,40}$/']]);
        DB::transaction(function () use ($data, $campaign) {
            $company = Company::lockForUpdate()->findOrFail($data['company_id']);
            if ($campaign->exists && $campaign->company_id !== $company->id && ($campaign->leads()->exists() || $campaign->conversations()->exists() || $campaign->messages()->exists() || count($campaign->channels ?? []))) {
                throw ValidationException::withMessages(['company_id' => 'Conserva la empresa: esta campaña ya tiene registros o cuentas vinculadas.']);
            }
            foreach (Campaign::where('company_id', $company->id)->when($campaign->exists, fn ($q) => $q->where('id', '!=', $campaign->id))->get() as $other) {
                if (array_intersect($data['meta_ad_ids'] ?? [], $other->meta_ad_ids ?? [])) {
                    throw ValidationException::withMessages(['meta_ad_ids' => 'Uno de los anuncios ya pertenece a la campaña «'.$other->name.'».']);
                }
            }
            $campaign->fill($data)->save();
            Marketing::activity('campaigns', 'Campaña guardada: '.$campaign->name, $campaign);
        });

        return redirect()->route('marketing.campaigns.index', ['company_id' => $campaign->company_id, 'campaign_id' => 'all'])->with('status', 'Campaña guardada correctamente.');
    }

    public function toggle(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);
        DB::transaction(function () use ($campaign) {
            $campaign->update(['status' => $campaign->status === 'active' ? 'paused' : 'active']);
            Marketing::activity('campaigns', 'Estado de campaña actualizado: '.$campaign->name, $campaign);
        });

        return back()->with('status', 'Estado de campaña actualizado.');
    }
}

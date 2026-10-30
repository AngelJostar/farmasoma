<?php

namespace App\Http\Controllers;

use App\Models\AutomaticReplyRun;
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
        return $this->listing($request, false);
    }

    public function history(Request $request)
    {
        return $this->listing($request, true);
    }

    private function listing(Request $request, bool $history)
    {
        $context = Marketing::scope($request);
        $context['campaigns'] = $context['campaigns']->filter(fn ($campaign) => ($campaign->status === 'ended') === $history);
        // A remembered selection must not hide all campaigns when switching to/from history.
        if ($context['campaign'] && ! $context['campaigns']->contains('id', $context['campaign']->id)) {
            $context['campaign'] = null;
            $context['scope']['campaign_id'] = 'all';
            $request->session()->put('campaign_id', 'all');
        }
        $companyBase = Campaign::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id));
        $historyCount = (clone $companyBase)->where('status', 'ended')->count();
        $base = (clone $companyBase)->where('status', $history ? '=' : '!=', 'ended')
            ->when($context['campaign'], fn ($q, $c) => $q->whereKey($c->id));
        $campaignIds = (clone $base)->select('id');
        $stats = [
            'Presupuesto registrado' => '$'.number_format((clone $base)->sum('budget'), 2),
            $history ? 'Campañas terminadas' : 'Campañas activas' => $history ? (clone $base)->count() : (clone $base)->where('status', 'active')->count(),
            'Leads' => Lead::whereIn('campaign_id', clone $campaignIds)->count(),
            'Conversaciones' => Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))
                ->where(fn ($q) => $q->whereIn('campaign_id', clone $campaignIds)
                    ->orWhereHas('messages', fn ($m) => $m->whereIn('campaign_id', clone $campaignIds)))->count(),
        ];
        $items = $base->with('company')->withCount('leads')
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('q').'%')->orWhere('objective', 'like', '%'.$request->input('q').'%')->orWhere('meta_ad_ids', 'like', '%'.$request->input('q').'%')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('channel'), fn ($q) => $q->where(fn ($s) => $s->where('channel', $request->input('channel'))->orWhereJsonContains('channels', $request->input('channel'))))
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('marketing.campaigns', $context + compact('items', 'stats', 'history', 'historyCount'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canManage(), 403);

        return $this->index($request);
    }

    public function edit(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);
        if ($campaign->status === 'ended') {
            return redirect()->route('marketing.campaigns.history', ['company_id' => $campaign->company_id, 'campaign_id' => 'all']);
        }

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
        $creating = ! $campaign->exists;
        $raw = $request->input('meta_ad_ids', '');
        if (is_string($raw)) {
            $request->merge(['meta_ad_ids' => array_values(array_unique(array_filter(array_map('trim', preg_split('/[,\r\n]+/', $raw)))))]);
        }
        $data = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id'], 'name' => ['required', 'string', 'max:200'], 'channel' => ['required', Rule::in(array_keys(Marketing::CHANNELS))], 'status' => ['required', Rule::in(array_keys(Campaign::STATUSES))], 'start_date' => ['nullable', 'date'], 'end_date' => ['nullable', 'date', $request->filled('start_date') ? 'after_or_equal:start_date' : 'nullable'], 'budget' => ['required', 'numeric', 'min:0', 'max:999999999999.99'], 'objective' => ['nullable', 'string', 'max:3000'], 'meta_ad_ids' => ['nullable', 'array', 'max:100'], 'meta_ad_ids.*' => ['required', 'string', 'regex:/^[0-9]{1,40}$/']]);
        $campaign = DB::transaction(function () use ($data, $campaign) {
            $company = Company::lockForUpdate()->findOrFail($data['company_id']);
            $current = $campaign->exists ? Campaign::lockForUpdate()->findOrFail($campaign->id) : $campaign;
            $this->ensureOpen($current);
            if ($current->exists && $current->company_id !== $company->id && ($current->leads()->exists() || $current->conversations()->exists() || $current->messages()->exists() || count($current->channels ?? []))) {
                throw ValidationException::withMessages(['company_id' => 'Conserva la empresa: esta campaña ya tiene registros o cuentas vinculadas.']);
            }
            foreach (Campaign::where('company_id', $company->id)->when($current->exists, fn ($q) => $q->where('id', '!=', $current->id))->get() as $other) {
                if (array_intersect($data['meta_ad_ids'] ?? [], $other->meta_ad_ids ?? [])) {
                    throw ValidationException::withMessages(['meta_ad_ids' => 'Uno de los anuncios ya pertenece a la campaña «'.$other->name.'».']);
                }
            }
            $current->fill($data)->save();
            if ($current->status === 'ended') {
                $this->stopAgent($current);
            }
            Marketing::activity('campaigns', ($current->status === 'ended' ? 'Campaña terminada: ' : 'Campaña guardada: ').$current->name, $current);

            return $current;
        });

        $redirect = route($campaign->status === 'ended' ? 'marketing.campaigns.history' : 'marketing.campaigns.index', ['company_id' => $campaign->company_id, 'campaign_id' => 'all']);
        if ($request->expectsJson()) {
            return response()->json(['redirect' => $redirect], $creating ? 201 : 200);
        }

        return redirect()->to($redirect)->with('status', 'Campaña guardada correctamente.');
    }

    public function toggle(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);
        DB::transaction(function () use ($campaign) {
            Company::lockForUpdate()->findOrFail($campaign->company_id);
            $current = Campaign::lockForUpdate()->findOrFail($campaign->id);
            abort_unless((int) $current->company_id === (int) $campaign->company_id, 409);
            $this->ensureOpen($current);
            $current->update(['status' => $current->status === 'active' ? 'paused' : 'active']);
            Marketing::activity('campaigns', 'Estado de campaña actualizado: '.$current->name, $current);
        });

        return back()->with('status', 'Estado de campaña actualizado.');
    }

    public function finish(Request $request, Campaign $campaign)
    {
        abort_unless($request->user()->canManage(), 403);
        DB::transaction(function () use ($campaign) {
            Company::lockForUpdate()->findOrFail($campaign->company_id);
            $current = Campaign::lockForUpdate()->findOrFail($campaign->id);
            abort_unless((int) $current->company_id === (int) $campaign->company_id, 409);
            if ($current->status === 'ended') {
                return;
            }
            $current->update(['status' => 'ended']);
            $this->stopAgent($current);
            Marketing::activity('campaigns', 'Campaña terminada: '.$current->name, $current);
        });

        return redirect()->route('marketing.campaigns.history', ['company_id' => $campaign->company_id, 'campaign_id' => 'all'])
            ->with('status', 'La campaña pasó al historial. Sus leads y conversaciones se conservaron.');
    }

    private function ensureOpen(Campaign $campaign): void
    {
        if ($campaign->status === 'ended') {
            throw ValidationException::withMessages(['status' => 'Esta campaña ya terminó y se conserva en el historial.']);
        }
    }

    private function stopAgent(Campaign $campaign): void
    {
        // Preserve settings and history; invalidate pending drafts and automatic jobs atomically.
        foreach ($campaign->conversations()->where('company_id', $campaign->company_id)->lockForUpdate()->get() as $conversation) {
            $conversation->update(['ai_mode' => 'off', 'ai_paused' => true, 'ai_activated_by' => null,
                'ai_revision' => $conversation->ai_revision + 1, 'ai_mode_changed_at' => now()]);
            AutomaticReplyRun::where('conversation_id', $conversation->id)->where('status', 'queued')
                ->update(['status' => 'cancelled', 'failure_code' => 'campaign_ended']);
        }
    }
}

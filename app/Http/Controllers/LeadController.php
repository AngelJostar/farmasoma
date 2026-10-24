<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\User;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController extends Controller
{
    public function index(Request $request)
    {
        $context = Marketing::scope($request);
        $base = Lead::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id));
        $stats = ['Leads totales' => (clone $base)->count(), 'Nuevos' => (clone $base)->where('status', 'nuevo')->count(), 'En seguimiento' => (clone $base)->where('status', 'seguimiento')->count(), 'Convertidos' => (clone $base)->where('status', 'convertido')->count()];
        $items = $base->with(['company', 'campaign', 'advisor'])->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('q').'%')->orWhere('email', 'like', '%'.$request->input('q').'%')->orWhere('phone', 'like', '%'.$request->input('q').'%')))->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))->when($request->filled('assigned_to'), fn ($q) => $q->where('assigned_to', $request->input('assigned_to')))->latest()->paginate(20)->withQueryString();

        return view('marketing.leads', $context + compact('items', 'stats') + ['advisors' => User::where('active', true)->orderBy('name')->get()]);
    }

    public function show(Request $request, Lead $lead)
    {
        return view('marketing.lead', Marketing::scope($request) + ['lead' => $lead->load(['company', 'campaign', 'advisor'])]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canEditLeads(), 403);
        $context = Marketing::scope($request);

        return view('marketing.form', $context + ['entity' => new Lead(['company_id' => $context['company']?->id, 'campaign_id' => $context['campaign']?->id, 'status' => 'nuevo']), 'kind' => 'leads', 'advisors' => User::where('active', true)->orderBy('name')->get()]);
    }

    public function edit(Request $request, Lead $lead)
    {
        abort_unless($request->user()->canEditLeads(), 403);

        return view('marketing.form', Marketing::scope($request) + ['entity' => $lead, 'kind' => 'leads', 'advisors' => User::where('active', true)->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Lead);
    }

    public function update(Request $request, Lead $lead)
    {
        return $this->save($request, $lead);
    }

    private function save(Request $request, Lead $lead)
    {
        abort_unless($request->user()->canEditLeads(), 403);
        $data = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id'], 'campaign_id' => ['nullable', 'integer', Rule::exists('campaigns', 'id')->where('company_id', $request->input('company_id'))], 'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('active', true)], 'name' => ['required', 'string', 'max:200'], 'phone' => ['nullable', 'required_without:email', 'string', 'max:80'], 'email' => ['nullable', 'required_without:phone', 'email', 'max:255'], 'status' => ['required', Rule::in(array_keys(Lead::STATUSES))], 'source' => ['nullable', 'string', 'max:200'], 'notes' => ['nullable', 'string', 'max:10000']]);
        if ($lead->exists && $lead->company_id !== (int) $data['company_id'] && $lead->conversations()->exists()) {
            throw ValidationException::withMessages(['company_id' => 'Este lead ya tiene conversaciones. Conserva su empresa.']);
        }
        DB::transaction(function () use ($lead, $data) {
            $lead->fill($data)->save();
            Marketing::activity('leads', 'Lead guardado: '.$lead->name, $lead);
        });

        return redirect()->route('marketing.leads.index',['company_id' => $lead->company_id, 'campaign_id' => $lead->campaign_id ?? 'all'])->with('status','Lead guardado correctamente.');
    }
}

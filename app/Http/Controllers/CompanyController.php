<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Lead;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $context = Marketing::scope($request);
        $base = Company::when($context['company'], fn ($q, $c) => $q->whereKey($c->id));
        $stats = ['Empresas en este espacio' => (clone $base)->count(), 'Empresas activas' => (clone $base)->where('status', 'active')->count(), 'Campañas' => $context['campaigns']->count(), 'Leads registrados' => Lead::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->count()];
        $items = $base->withCount(['campaigns', 'leads', 'conversations'])->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('q').'%')->orWhere('industry', 'like', '%'.$request->input('q').'%')->orWhere('email', 'like', '%'.$request->input('q').'%')->orWhere('website', 'like', '%'.$request->input('q').'%')))->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))->orderBy('name')->paginate(20)->withQueryString();

        return view('marketing.companies', $context + compact('items', 'stats'));
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canManage(), 403);

        return view('marketing.form', Marketing::scope($request) + ['entity' => new Company(['status' => 'active']), 'kind' => 'companies']);
    }

    public function edit(Request $request, Company $company)
    {
        abort_unless($request->user()->canManage(), 403);

        return view('marketing.form', Marketing::scope($request) + ['entity' => $company, 'kind' => 'companies']);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Company);
    }

    public function update(Request $request, Company $company)
    {
        return $this->save($request, $company);
    }

    private function save(Request $request, Company $company)
    {
        abort_unless($request->user()->canManage(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:200', Rule::unique('companies')->ignore($company->id)], 'industry' => ['nullable', 'string', 'max:200'], 'website' => ['nullable', 'url:http,https', 'max:255'], 'contact_name' => ['nullable', 'string', 'max:200'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'string', 'max:80'], 'status' => ['required', Rule::in(array_keys(Company::STATUSES))], 'is_favorite' => ['nullable', 'boolean']]);
        $data['is_favorite'] = $request->boolean('is_favorite');
        DB::transaction(function () use ($company, $data) {
            $company->fill($data)->save();
            Marketing::activity('companies', 'Empresa guardada: '.$company->name, $company);
        });

        return redirect()->route('marketing.companies.index', ['company_id' => $company->id, 'campaign_id' => 'all'])->with('status', 'Empresa guardada correctamente.');
    }

    public function toggle(Request $request, Company $company)
    {
        abort_unless($request->user()->canManage(), 403);
        DB::transaction(function () use ($company) {
            $company->update(['status' => $company->status === 'active' ? 'inactive' : 'active']);
            Marketing::activity('companies', 'Estado de empresa actualizado: '.$company->name, $company);
        });

        return back()->with('status', 'Estado de empresa actualizado.');
    }

    public function favorite(Request $request, Company $company)
    {
        abort_unless($request->user()->canManage(), 403);
        $request->validate(['is_favorite' => ['required', 'boolean']]);
        $company->update(['is_favorite' => $request->boolean('is_favorite')]);

        return back()->with('status','Favoritas actualizadas.');
    }
}

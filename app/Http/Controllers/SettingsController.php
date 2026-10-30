<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use App\Models\Company;
use App\Models\WorkspaceSetting;
use App\Services\WhatsAppReceiver;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SettingsController extends Controller
{
    public function index(Request $request)
    {
        return view('marketing.settings', Marketing::scope($request));
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->canManage(), 403);
        $data = $request->validate(['workspace_name' => ['required', 'string', 'max:200'], 'timezone' => ['required', 'timezone']]);
        WorkspaceSetting::updateOrCreate(['key' => 'preferences'], ['value' => array_merge(WorkspaceSetting::preferences(), $data)]);

        return back()->with('status', 'Preferencias guardadas.');
    }

    public function channel(Request $request, Company $company, string $channel)
    {
        abort_unless($request->user()->canManage(), 403);
        abort_unless(isset(Marketing::CHANNELS[$channel]) && $channel !== 'whatsapp', 404);
        $data = $request->validate(['account_name' => ['required', 'string', 'max:200'], 'account_identifier' => ['required', 'string', 'max:200'], 'profile_url' => ['nullable', 'url:http,https', 'max:2000'], 'network' => ['nullable', Rule::in(['TikTok', 'LinkedIn', 'YouTube', 'Otros canales'])]]);
        $data['network'] = $channel === 'other' ? ($data['network'] ?? 'Otros canales') : Marketing::NETWORKS[$channel];
        DB::transaction(function () use ($company, $data, $channel) {
            $locked = Company::lockForUpdate()->findOrFail($company->id);
            if ($channel === 'facebook' && \App\Models\FacebookConnection::where('company_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['account_identifier' => 'Actualiza la página desde la conexión de Facebook para verificar su identidad.']);
            }
            if ($channel === 'instagram' && \App\Models\InstagramConnection::where('company_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['account_identifier' => 'Actualiza la cuenta desde la conexión de Instagram para verificar su identidad.']);
            }
            $channels = $locked->channels ?? [];
            $channels[$channel] = $data;
            $locked->update(['channels' => $channels]);
        });

        return back()->with('status', 'Cuenta registrada. Puedes vincularla a sus campañas.');
    }

    public function link(Request $request, WhatsAppReceiver $receiver)
    {
        abort_unless($request->user()->canManage(), 403);
        $data = $request->validate(['company_id' => ['required', 'integer', 'exists:companies,id'], 'campaign_id' => ['required', 'integer', Rule::exists('campaigns', 'id')->where('company_id', $request->input('company_id'))], 'channels' => ['required', 'array', 'min:1', 'max:8'], 'channels.*' => ['required', 'distinct', Rule::in(array_keys(Marketing::CHANNELS))]]);
        DB::transaction(function () use ($data, $receiver) {
            $company = Company::lockForUpdate()->findOrFail($data['company_id']);
            foreach ($data['channels'] as $key) {
                $ready = $key === 'whatsapp' ? ($receiver->status($company)['ready']) : filled(data_get($company->channels, $key.'.account_name')) && filled(data_get($company->channels, $key.'.account_identifier'));
                if (! $ready) {
                    throw ValidationException::withMessages(['channels' => 'Configura cada cuenta antes de vincularla.']);
                }
            }
            $campaign = Campaign::lockForUpdate()->findOrFail($data['campaign_id']);
            $channels = array_values(array_unique(array_merge($campaign->channels ?? [], $data['channels'])));
            $networks = array_values(array_unique(array_merge($campaign->social_networks ?? [], array_map(fn ($key) => data_get($company->channels, $key.'.network', Marketing::NETWORKS[$key]), $data['channels']))));
            $campaign->update(['channels' => $channels, 'social_networks' => $networks]);
            Marketing::activity('campaigns', 'Cuentas vinculadas: '.$campaign->name, $campaign);
        });

        return back()->with('status','Cuentas vinculadas a la campaña.');
    }
}

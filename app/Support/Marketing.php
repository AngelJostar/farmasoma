<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Company;
use App\Models\WorkspaceSetting;
use Illuminate\Http\Request;

class Marketing
{
    public const CHANNELS = ['whatsapp' => 'WhatsApp Business', 'meta' => 'Meta Ads', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'chatgpt' => 'ChatGPT', 'x' => 'X', 'google' => 'Google Ads', 'other' => 'Otros canales'];

    public const NETWORKS = ['whatsapp' => 'WhatsApp', 'meta' => 'Meta Ads', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'chatgpt' => 'ChatGPT', 'x' => 'X', 'google' => 'Google Ads', 'other' => 'Otros canales'];

    public const ATTRIBUTIONS = ['meta_ad_id' => 'Anuncio de Meta identificado', 'conversation' => 'Seguimiento de conversación', 'default' => 'Campaña predeterminada', 'none' => 'Sin campaña atribuida', 'ambiguous' => 'Anuncio con asignación ambigua'];

    public static function scope(Request $request): array
    {
        $request->validate(['company_id' => ['nullable', 'regex:/^(all|[0-9]+)$/'], 'campaign_id' => ['nullable', 'regex:/^(all|[0-9]+)$/']]);
        $companyId = $request->query('company_id', $request->session()->get('company_id'));
        $company = $companyId === 'all' ? null : ($companyId ? Company::find($companyId) : Company::orderBy('id')->first());
        $campaignId = $request->query('campaign_id', $request->session()->get('campaign_id'));
        $campaign = $campaignId && $campaignId !== 'all' ? Campaign::when($company, fn ($q) => $q->where('company_id', $company->id))->find($campaignId) : null;
        $request->session()->put(['company_id' => $company?->id ?? 'all', 'campaign_id' => $campaign?->id ?? 'all']);

        return ['preferences' => WorkspaceSetting::preferences(), 'company' => $company, 'campaign' => $campaign, 'scope' => ['company_id' => $company?->id ?? 'all', 'campaign_id' => $campaign?->id ?? 'all'], 'companies' => Company::withCount(['campaigns', 'leads', 'conversations'])->orderBy('name')->get(), 'campaigns' => Campaign::when($company, fn ($q) => $q->where('company_id', $company->id))->orderBy('name')->get()];
    }

    public static function activity(string $type, string $description, $entity): void
    {
        Activity::create(['type' => $type, 'description' => $description, 'company_id' => $entity instanceof Company ? $entity->id : $entity->company_id, 'campaign_id' => $entity instanceof Campaign ? $entity->id : ($entity->campaign_id ?? null), 'user_id' => auth()->id()]);
    }

    public static function safeUrl(?string $url): ?string
    {
        if (! $url || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);

        return in_array($parts['scheme'] ?? '', ['http', 'https'], true) && ! isset($parts['user']) && ! isset($parts['pass']) ? $url : null;
    }

    public static function badge(?string $status): string
    {
        return in_array($status, ['active', 'convertido', 'converted', 'calificado', 'interesado'], true) ? 'green' : (in_array($status, ['paused', 'seguimiento', 'waiting'], true) ? 'amber' : (in_array($status, ['nuevo', 'draft'], true) ? 'blue' : ''));
    }
}

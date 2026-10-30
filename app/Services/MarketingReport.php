<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Lead;
use App\Support\Marketing;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MarketingReport
{
    public function data(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', $request->filled('from') ? 'after_or_equal:from' : 'nullable']]);
        $context = Marketing::scope($request);
        $timezone = $context['preferences']['timezone'] ?? 'America/Mexico_City';
        $from = $request->filled('from') ? Carbon::parse($request->input('from'), $timezone)->startOfDay()->utc() : null;
        $to = $request->filled('to') ? Carbon::parse($request->input('to'), $timezone)->endOfDay()->utc() : null;
        $range = fn ($q) => $q->when($from, fn ($s) => $s->where('created_at', '>=', $from))->when($to, fn ($s) => $s->where('created_at', '<=', $to));
        $leads = $range(Lead::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id)))->get();
        $conversations = $range(Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->forCampaign($context['campaign']?->id))->with('messages')->get();
        $campaigns = $context['campaigns']->when($context['campaign'], fn ($list, $c) => $list->where('id', $c->id))->load('company');
        $converted = $leads->where('status', 'convertido')->count();
        $stats = ['Leads registrados' => $leads->count(), 'Conversaciones' => $conversations->count(), 'Leads convertidos' => $converted, 'Tasa de conversión' => ($leads->count() ? round($converted / $leads->count() * 100, 1) : 0).'%'];
        $rows = $campaigns->map(function ($c) use ($leads, $conversations) {
            $group = $leads->where('campaign_id', $c->id);
            $converted = $group->where('status', 'convertido')->count();
            $channels = array_unique(array_filter(array_merge([$c->channel], $c->channels ?? [])));

            return ['campaign' => $c->name, 'company' => $c->company->name, 'channel' => implode(', ', array_map(fn ($key) => Marketing::CHANNELS[$key] ?? $key, $channels)), 'leads' => $group->count(), 'conversations' => $conversations->filter(fn ($row) => $row->campaign_id === $c->id || $row->messages->contains('campaign_id', $c->id))->count(), 'converted' => $converted, 'rate' => ($group->count() ? round($converted / $group->count() * 100, 1) : 0).'%', 'budget' => $c->budget];
        });
        $unassigned = $leads->whereNull('campaign_id');
        $unassignedConversations = $conversations->filter(fn ($row) => ! $row->campaign_id && ! $row->messages->contains(fn ($m) => $m->campaign_id !== null));
        if ($unassigned->count() || $unassignedConversations->count()) {
            $rows->push(['campaign' => 'Sin campaña', 'company' => $context['company']?->name ?? 'Todas las empresas', 'channel' => '—', 'leads' => $unassigned->count(), 'conversations' => $unassignedConversations->count(), 'converted' => $unassigned->where('status', 'convertido')->count(), 'rate' => ($unassigned->count() ? round($unassigned->where('status', 'convertido')->count() / $unassigned->count() * 100, 1) : 0).'%', 'budget' => 0]);
        }

        return $context + compact('stats', 'leads', 'rows');
    }
}

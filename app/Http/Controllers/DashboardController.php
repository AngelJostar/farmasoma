<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Conversation;
use App\Models\Lead;
use App\Services\MarketingReport;
use App\Services\WhatsAppReceiver;
use App\Support\Marketing;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, WhatsAppReceiver $receiver, MarketingReport $report)
    {
        $tab = match ($request->query('tab')) {
            'summary' => 'summary',
            'general' => 'general',
            'reports' => 'reports',
            default => 'channels',
        };
        if ($tab === 'reports') {
            return view('marketing.dashboard', $report->data($request) + ['tab' => $tab]);
        }

        $context = Marketing::scope($request);
        $leads = Lead::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id));
        $conversations = Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->forCampaign($context['campaign']?->id);
        $stats = ['Leads' => (clone $leads)->count(), 'Conversaciones activas' => (clone $conversations)->whereNotIn('status', ['closed', 'cerrada', 'resuelta'])->count(), 'Sin asignar' => (clone $leads)->whereNull('assigned_to')->count(), 'Convertidos' => (clone $leads)->where('status', 'convertido')->count()];
        $recent = (clone $conversations)->with('lead')->latest('last_message_at')->limit(6)->get();
        $stages = (clone $leads)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $top = $context['campaigns']->when($context['campaign'], fn ($list, $c) => $list->where('id', $c->id))->loadCount('leads')->sortByDesc('leads_count')->take(5);
        $activity = Activity::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id))->latest()->limit(8)->get();

        return view('marketing.dashboard', $context + compact('stats', 'recent', 'stages', 'top', 'activity', 'tab') + [
            'whatsapp' => $receiver->status($context['company']),
            'facebookConnection' => $context['company'] ? \App\Models\FacebookConnection::where('company_id', $context['company']->id)->first(['id', 'company_id', 'page_id', 'page_name', 'status', 'verified_at']) : null,
            'instagramConnection' => $context['company'] ? \App\Models\InstagramConnection::where('company_id', $context['company']->id)->first(['id', 'company_id', 'facebook_connection_id', 'page_id', 'instagram_user_id', 'username', 'name', 'status']) : null,
        ]);
    }
}

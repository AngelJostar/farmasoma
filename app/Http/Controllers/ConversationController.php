<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\CampaignResource;
use App\Models\Message;
use App\Support\Marketing;
use App\Support\ConversationAccess;
use App\Support\QuestionResourceReply;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $context = Marketing::scope($request);
        $base = Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->forCampaign($context['campaign']?->id);
        $stats = ['Conversaciones' => (clone $base)->count(), 'Mensajes entrantes' => Message::whereIn('conversation_id', (clone $base)->select('id'))->where('direction', 'in')->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id))->count(), 'Sin asignar' => (clone $base)->whereNull('assigned_to')->count(), 'Con campaña atribuida' => (clone $base)->where(fn ($q) => $q->whereNotNull('campaign_id')->orWhereHas('messages', fn ($m) => $m->whereNotNull('campaign_id')))->count()];
        $items = $base->with(['company', 'lead', 'campaign', 'advisor', 'pendingHumanRequest', 'previewMessages' => fn ($q) => $q->when($context['campaign'], fn ($m, $c) => $m->where('campaign_id', $c->id))])->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('contact_name', 'like', '%'.$request->input('q').'%')->orWhere('wa_id', 'like', '%'.$request->input('q').'%')->orWhereHas('lead', fn ($l) => $l->where('name', 'like', '%'.$request->input('q').'%')->orWhere('phone', 'like', '%'.$request->input('q').'%'))->orWhereHas('messages', fn ($m) => $m->when($context['campaign'], fn ($mq, $c) => $mq->where('campaign_id', $c->id))->where('body', 'like', '%'.$request->input('q').'%'))))->latest('last_message_at')->get();
        $selected = $items->firstWhere('id', $request->integer('conversation'));
        if ($selected) {
            $selected->load(['messages' => fn ($q) => $q->when($context['campaign'], fn ($mq, $c) => $mq->where('campaign_id', $c->id)), 'messages.campaign']);
        }

        $agentCampaign = $context['campaign'];
        $agentCompany = $agentCampaign?->company;
        $agentSettings = array_replace([
            'enabled' => false, 'name' => 'Asistente de '.($agentCampaign?->name ?? 'la campaña'),
            'instructions' => 'Responde en español con un tono amable y claro. Si falta información, solicita apoyo de un asesor.',
            'knowledge' => '', 'mode' => 'supervised',
        ], $agentCampaign?->ai_settings ?? []);
        $agentResources = $agentCampaign && $request->user()->canManage()
            ? CampaignResource::withTrashed()->where('campaign_id', $agentCampaign->id)->latest('id')->get()->map->presentation()->values()->all()
            : [];
        $agentResourceLimits = CampaignResource::limits();
        $agentConnectionReady = filled(config('ai.api_key'));
        $replyConnectionReady = filled(config('whatsapp.access_token'));
        $canReply = $selected && ConversationAccess::canReply($request->user(), $selected);
        $latestIncoming = $canReply ? $selected->messages()->reorder()->where('direction', 'in')->orderByDesc('sent_at')->orderByDesc('id')->first() : null;
        // question_reply is written only after the receiver verifies the offered button.
        // Preparing the draft revalidates the current question, resource and conversation.
        $resourceChoiceReady = $latestIncoming && (int) $latestIncoming->campaign_id === (int) $selected->campaign_id
            && QuestionResourceReply::requested($latestIncoming);
        $messageResourceDownloads = [];
        if ($selected && $request->user()->canManage()) {
            $resources = CampaignResource::query()->whereIn('id', $selected->messages->map(fn ($message) => data_get($message->metadata, 'attachment.resource_id'))->filter())
                ->whereHas('campaign', fn ($query) => $query->where('company_id', $selected->company_id))->get()->keyBy('id');
            foreach ($selected->messages as $message) {
                $resource = $resources->get(data_get($message->metadata, 'attachment.resource_id'));
                if ($message->direction === 'out' && $resource && (int) $resource->campaign_id === (int) $message->campaign_id
                    && (int) $resource->campaign_id === (int) data_get($message->metadata, 'attachment.campaign_id')) {
                    $messageResourceDownloads[$message->id] = route('marketing.campaigns.resources.download', [$resource->campaign_id, $resource->id]);
                }
            }
        }

        return view('marketing.conversations', $context + compact('items', 'selected', 'stats', 'agentCampaign', 'agentCompany', 'agentSettings', 'agentResources', 'agentResourceLimits', 'agentConnectionReady', 'replyConnectionReady', 'resourceChoiceReady', 'canReply', 'messageResourceDownloads'));
    }
}

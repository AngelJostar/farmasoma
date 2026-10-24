<?php

namespace App\Http\Controllers;

use App\Models\Conversation;
use App\Models\Message;
use App\Support\Marketing;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $context = Marketing::scope($request);
        $base = Conversation::when($context['company'], fn ($q, $c) => $q->where('company_id', $c->id))->forCampaign($context['campaign']?->id);
        $stats = ['Conversaciones' => (clone $base)->count(), 'Mensajes entrantes' => Message::whereIn('conversation_id', (clone $base)->select('id'))->where('direction', 'in')->when($context['campaign'], fn ($q, $c) => $q->where('campaign_id', $c->id))->count(), 'Sin asignar' => (clone $base)->whereNull('assigned_to')->count(), 'Con campaña atribuida' => (clone $base)->where(fn ($q) => $q->whereNotNull('campaign_id')->orWhereHas('messages', fn ($m) => $m->whereNotNull('campaign_id')))->count()];
        $items = $base->with(['lead', 'campaign', 'advisor', 'previewMessages' => fn ($q) => $q->when($context['campaign'], fn ($m, $c) => $m->where('campaign_id', $c->id))])->when($request->filled('q'), fn ($q) => $q->where(fn ($s) => $s->where('contact_name', 'like', '%'.$request->input('q').'%')->orWhere('wa_id', 'like', '%'.$request->input('q').'%')->orWhereHas('lead', fn ($l) => $l->where('name', 'like', '%'.$request->input('q').'%')->orWhere('phone', 'like', '%'.$request->input('q').'%'))->orWhereHas('messages', fn ($m) => $m->when($context['campaign'], fn ($mq, $c) => $mq->where('campaign_id', $c->id))->where('body', 'like', '%'.$request->input('q').'%'))))->latest('last_message_at')->get();
        $selected = $items->firstWhere('id', $request->integer('conversation'));
        if ($selected) {
            $selected->load(['messages' => fn ($q) => $q->when($context['campaign'], fn ($mq, $c) => $mq->where('campaign_id', $c->id)), 'messages.campaign']);
        }

        return view('marketing.conversations', $context + compact('items', 'selected', 'stats'));
    }
}

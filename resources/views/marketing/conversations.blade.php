@extends('layouts.marketing')
@section('title','Conversaciones')
@section('content')
@include('marketing.scope',['companyOnly'=>true])
<x-marketing-workspace label="Conversaciones">
    <x-slot:navigation>
        <a class="is-active" href="#conversation-inbox" aria-current="location"><x-icon name="inbox" />Bandeja de entrada</a>
        @if($selected)<a href="#conversation-detail"><x-icon name="conversation" />Conversación</a>@endif
    </x-slot:navigation>
    <x-slot:actions>@include('marketing.conversation-actions')</x-slot:actions>
    <x-slot:subnav>
        <a href="#conversation-search"><x-icon name="search" />Buscar contacto</a>
        <a href="#campaign-scope"><x-icon name="campaign" />Campañas</a>
        @if($canReply)<a href="#conversation-composer"><x-icon name="edit" />Escribir respuesta</a>@endif
        <a href="{{ route('marketing.dashboard',array_merge($scope,['channel'=>'whatsapp'])) }}"><x-icon name="settings" />Configurar WhatsApp</a>
    </x-slot:subnav>
    <div class="m-view">
        @include('marketing.campaign-scope')
<section class="m-view m-conversations-view" aria-label="Bandeja de conversaciones" data-conversation-live data-user-id="{{ auth()->id() }}" data-selected-conversation="{{ $selected?->id }}">
<div class="m-conversation-shell">
    <section class="panel m-panel" id="conversation-inbox">
        <div class="panel-head m-panel-head m-inbox-heading">
            <h2>Bandeja de entrada</h2>
            @if($agentCampaign && auth()->user()->canManage())<button class="btn m-inbox-agent" type="button" data-dialog-open="conversation-agent-settings" aria-haspopup="dialog" aria-controls="conversation-agent-settings" aria-label="Configurar agente" title="Configurar agente de {{ $agentCampaign->name }}"><x-icon name="automation" size="14" /><span>Configurar agente</span></button>@endif
            <div class="m-inbox-counters" data-conversation-fragment="counters" role="group" aria-label="Indicadores de conversaciones">
                @foreach($stats as $label=>$value)
                    <span class="m-inbox-counter" role="img" tabindex="0" aria-label="{{ $label }}: {{ is_numeric($value) ? number_format($value) : $value }}">
                        <x-icon :name="['conversation','inbox','user-unassigned','campaign'][$loop->index]" size="16" />
                        <strong aria-hidden="true">{{ is_numeric($value) ? number_format($value) : $value }}</strong>
                        <span class="m-inbox-counter-tooltip" aria-hidden="true">{{ $label }}: {{ is_numeric($value) ? number_format($value) : $value }}</span>
                    </span>
                @endforeach
            </div>
        </div><div id="conversation-search">@include('marketing.filters',['placeholder'=>'Buscar por contacto, teléfono o mensaje…'])</div><div class="m-conversation-list" data-conversation-fragment="inbox">
        @forelse($items as $item)
            <div class="m-conversation-row {{ $selected?->id===$item->id?'is-selected':'' }}">
                <a class="btn m-conversation-item" href="{{ route('marketing.conversations',array_merge($scope,['conversation'=>$item->id,'q'=>request('q')])) }}" @if($selected?->id===$item->id) aria-current="true" @endif>
                    <span class="m-avatar">{{ mb_strtoupper(mb_substr($item->contact_name?:$item->lead?->name?:'C',0,1)) }}</span>
                    <span class="m-cell-stack"><strong>{{ $item->contact_name?:$item->lead?->name?:$item->wa_id }}</strong><span class="muted small m-conversation-preview">{{ $item->previewMessages->first()?->body ?: ($campaign ? 'Sin mensajes recibidos' : ($item->last_message ?: 'Sin mensajes recibidos')) }}</span><span class="m-conversation-date muted small">{{ ($item->previewMessages->first()?->sent_at ?? $item->last_message_at)?->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i')??'Fecha no disponible' }}</span><span class="m-row-actions"><span class="badge blue">{{ \App\Support\Marketing::CHANNELS[$item->channel]??$item->channel }}</span>@if($item->campaign)<span class="badge purple">{{ $item->campaign->name }}</span>@endif</span></span>
                </a>
                <div class="m-conversation-row-controls">
                    @include('marketing.conversation-handoff-button',['handoffConversation'=>$item,'compactHandoff'=>true])
                    @include('marketing.conversation-mode-button',['modeConversation'=>$item])
                </div>
            </div>
        @empty<p class="m-list-empty muted">Sin mensajes recibidos para esta selección.</p>@endforelse
    </div></section>
    <div class="panel m-conversation-detail" id="conversation-detail">
    @if($selected)
        <div class="panel-head m-panel-head m-conversation-header" data-conversation-fragment="contact">
            <div class="m-conversation-contact"><span class="m-avatar">{{ mb_strtoupper(mb_substr($selected->contact_name?:$selected->lead?->name?:'C',0,1)) }}</span><div class="m-cell-stack"><h2>{{ $selected->contact_name?:$selected->lead?->name?:$selected->wa_id }}</h2><span class="muted small">{{ $selected->lead?->phone?:$selected->wa_id }}</span></div></div>
            <dl class="m-conversation-summary">
                @foreach(['Empresa'=>$selected->company->name,'Campaña inicial'=>$selected->campaign?->name??'Sin campaña','Asesor'=>$selected->advisor?->name??'Sin asignar'] as $label=>$value)
                    <div><dt>{{ $label }}</dt><dd @if($label==='Asesor') data-conversation-advisor @endif>{{ $value }}</dd></div>
                @endforeach
            </dl>
            @include('marketing.conversation-handoff-button',['handoffConversation'=>$selected,'compactHandoff'=>false])
            <span class="badge blue m-conversation-channel">{{ \App\Support\Marketing::CHANNELS[$selected->channel]??$selected->channel }}</span>
        </div>
        @if($campaign)<p class="m-inbox-scope muted small">Mostrando mensajes atribuidos a {{ $campaign->name }}. Cambia a todas las campañas para consultar el historial completo.</p>@endif
        <div class="m-message-list" data-conversation-fragment="messages">
        @forelse($selected->messages as $message)
            @php
                $outgoing=$message->direction==='out';
                $deliveryLabels=['sending'=>'En proceso','sent'=>'Enviado','delivered'=>'Entregado','read'=>'Leído','failed'=>'Falló el envío','unknown'=>'Envío sin confirmar'];
                $messageTime=$message->sent_at??$message->created_at;
            @endphp
            <article class="m-message {{ $outgoing?'out':'' }}" @if($outgoing && (int)$message->user_id===(int)auth()->id() && $message->request_id) data-own-send-request="{{ $message->request_id }}" data-own-send-status="{{ $message->delivery_status }}" @endif><div class="m-message-meta"><span class="badge blue">{{ ['text'=>'Texto','image'=>'Imagen','video'=>'Video','audio'=>'Audio','document'=>'Documento','location'=>'Ubicación','button'=>'Botón','interactive'=>($outgoing?'Pregunta con opciones':'Respuesta seleccionada'),'sticker'=>'Sticker','contacts'=>'Contacto','reaction'=>'Reacción'][$message->type]??'Otro contenido' }}</span>
                @if($outgoing)<span class="badge {{ in_array($message->author_type,['ai_assisted','ai_automatic'],true)?'purple':'' }}">{{ ['ai_assisted'=>'IA revisada','ai_automatic'=>'IA automática','system'=>'Sistema'][$message->author_type]??'Humano' }}</span><span class="m-delivery-status {{ in_array($message->delivery_status,['failed','unknown'],true)?'needs-attention':'' }}">{{ $deliveryLabels[$message->delivery_status]??'Estado pendiente' }}</span>@else<span class="muted small">Recibido</span>@endif
            </div><p class="m-prewrap">{{ $message->body?:'Contenido recibido.' }}</p>
            @if($outgoing && data_get($message->metadata,'interactive.buttons'))<div class="m-question-buttons" role="group" aria-label="Opciones enviadas">@foreach(data_get($message->metadata,'interactive.buttons',[]) as $option)<span class="m-question-option">{{ $option['title']??'' }}</span>@endforeach</div>@endif
            @if($outgoing && data_get($message->metadata,'attachment.resource_id'))
                @include('marketing.conversation-message-resource')
            @elseif(in_array($message->type,['image','video','audio','document','sticker']))<div class="m-message-attachment">@if(data_get($message->metadata,'filename'))<strong class="small">{{ $message->metadata['filename'] }}</strong>@endif<span class="muted small">{{ $outgoing?'Archivo adjunto.':'Archivo recibido.' }} La descarga de este adjunto aún no está habilitada.</span></div>@endif
            @if($message->type==='location'&&isset($message->metadata['latitude'],$message->metadata['longitude']))<p class="muted small">{{ $message->metadata['latitude'] }}, {{ $message->metadata['longitude'] }}</p>@endif
            @if(!$outgoing)<x-referral :referral="$message->referral" :attribution="$message->attribution" :campaign="$message->campaign" />@endif<time class="m-message-time muted small" datetime="{{ $messageTime?->toIso8601String() }}">{{ $messageTime?->timezone($preferences['timezone']??'America/Mexico_City')->format('d/m/Y H:i')??'Fecha no disponible' }}</time></article>
        @empty<div class="m-empty"><x-icon name="conversation" size="28" /><h3>Sin mensajes recibidos para esta selección</h3><p class="muted">Los mensajes aparecerán aquí después de ser recibidos por el canal oficial.</p></div>@endforelse
        </div>
        @if($canReply) @include('marketing.conversation-composer') @endif
    @else<div class="m-empty"><div class="m-empty-icon"><x-icon name="conversation" size="28" /></div><h3>{{ $items->isEmpty()?'Sin mensajes recibidos':'Selecciona una conversación' }}</h3><p class="muted">Consulta el contacto, los mensajes y la campaña de origen.</p><a class="btn" href="{{ route('marketing.dashboard',array_merge($scope,['channel'=>'whatsapp'])) }}">Configurar WhatsApp</a></div>@endif
    </div>
</div></section>
    </div>
</x-marketing-workspace>
@include('marketing.conversation-agent-dialog')
@include('marketing.conversation-mode-dialog')
@include('marketing.conversation-handoff-dialog')
@endsection

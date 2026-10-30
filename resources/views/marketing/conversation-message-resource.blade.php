@php $attachment=\App\Support\ConversationResources::presentation(data_get($message->metadata,'attachment')); @endphp
@if($attachment)
<div class="m-resource-message-attachment"><x-icon name="report" :size="22" /><div><strong>{{ $attachment['name'] }}</strong><span class="muted small">{{ $attachment['original_name'] }} · {{ number_format($attachment['size']/1024,0) }} KB</span></div>@if(isset($messageResourceDownloads[$message->id]))<a class="btn" href="{{ $messageResourceDownloads[$message->id] }}" aria-label="Descargar {{ $attachment['name'] }}">Descargar</a>@endif</div>
@endif

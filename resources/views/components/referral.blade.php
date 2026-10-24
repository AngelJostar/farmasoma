@props(['referral'=>null,'attribution'=>null,'campaign'=>null])
@if($referral || $attribution || $campaign)
<div class="m-referral">
    <div class="m-referral-top"><span class="badge {{ $campaign ? 'purple' : '' }}">{{ $campaign?->name ?? 'Sin campaña atribuida' }}</span><span class="muted small">{{ \App\Support\Marketing::ATTRIBUTIONS[$attribution] ?? 'Origen registrado' }}</span></div>
    @if(data_get($referral,'headline'))<strong class="m-referral-headline">{{ $referral['headline'] }}</strong>@endif
    @if(data_get($referral,'body'))<p class="small m-prewrap">{{ $referral['body'] }}</p>@endif
    @if(data_get($referral,'source_id'))<p class="muted small">ID de origen: {{ $referral['source_id'] }}</p>@endif
    @if($url=\App\Support\Marketing::safeUrl(data_get($referral,'source_url')))<a class="m-source-link" href="{{ $url }}" target="_blank" rel="noopener noreferrer">Ver origen <x-icon name="external" size="13" /></a>@endif
</div>
@endif

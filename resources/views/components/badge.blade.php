@props(['status'=>null,'labels'=>[]])
<span class="badge m-badge {{ \App\Support\Marketing::badge($status) }}">{{ $labels[$status] ?? $status ?? 'Sin definir' }}</span>

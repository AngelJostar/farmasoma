@props(['items'])
<div class="m-stats">
@foreach($items as $label=>$value)
    <section class="panel m-stat"><span class="m-stat-icon"><x-icon :name="['summary','users','conversation','check'][$loop->index % 4]" /></span><div><span class="muted small">{{ $label }}</span><strong>{{ is_numeric($value) ? number_format($value) : $value }}</strong></div></section>
@endforeach
</div>

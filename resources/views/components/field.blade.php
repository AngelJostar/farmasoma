@props(['name','label','type'=>'text','value'=>null,'options'=>[],'required'=>false,'full'=>false,'hint'=>null,'idPrefix'=>'field'])
@php $fieldId=$idPrefix.'-'.$name; @endphp
<div class="m-field {{ $full ? 'full' : '' }}">
    <label for="{{ $fieldId }}">{{ $label }}{{ $required ? ' *' : '' }}</label>
    @if($type==='select')
        <select id="{{ $fieldId }}" name="{{ $name }}" class="select" @required($required) {{ $attributes }}>
            @foreach($options as $key=>$text)<option value="{{ $key }}" @selected((string)old($name,$value)===(string)$key)>{{ $text }}</option>@endforeach
        </select>
    @elseif($type==='textarea')
        <textarea id="{{ $fieldId }}" name="{{ $name }}" class="input m-textarea" rows="4" @required($required) {{ $attributes }}>{{ is_array(old($name,$value)) ? implode(chr(10),old($name,$value)) : old($name,$value) }}</textarea>
    @else
        <input id="{{ $fieldId }}" name="{{ $name }}" type="{{ $type }}" class="input" value="{{ $type==='password' ? '' : old($name,$value) }}" @required($required) {{ $attributes }}>
    @endif
    @if($hint)<small class="muted">{{ $hint }}</small>@endif
    @error($name)<small class="field-error">{{ $message }}</small>@enderror
</div>

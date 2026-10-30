@props(['name','label','type'=>'text','value'=>null,'options'=>[],'required'=>false,'full'=>false,'hint'=>null,'idPrefix'=>'field','useOld'=>true])
@php $fieldId=$idPrefix.'-'.$name; $fieldValue=$useOld?old($name,$value):$value; @endphp
<div class="m-field {{ $full ? 'full' : '' }}">
    <label for="{{ $fieldId }}">{{ $label }}{{ $required ? ' *' : '' }}</label>
    @if($type==='select')
        <select id="{{ $fieldId }}" name="{{ $name }}" class="select" @required($required) {{ $attributes }}>
            @foreach($options as $key=>$text)<option value="{{ $key }}" @selected((string)$fieldValue===(string)$key)>{{ $text }}</option>@endforeach
        </select>
    @elseif($type==='textarea')
        <textarea id="{{ $fieldId }}" name="{{ $name }}" class="input m-textarea" rows="4" @required($required) {{ $attributes }}>{{ is_array($fieldValue) ? implode(chr(10),$fieldValue) : $fieldValue }}</textarea>
    @else
        <input id="{{ $fieldId }}" name="{{ $name }}" type="{{ $type }}" class="input" value="{{ $type==='password' ? '' : $fieldValue }}" @required($required) {{ $attributes }}>
    @endif
    @if($hint)<small class="muted">{{ $hint }}</small>@endif
    @if($useOld) @error($name)<small class="field-error">{{ $message }}</small>@enderror @endif
</div>

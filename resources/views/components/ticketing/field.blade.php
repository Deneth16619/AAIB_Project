@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'empty' => null, 'hint' => null, 'id' => null])
{{-- One labelled field: a select when options are given, a textarea for type="textarea", otherwise an input. --}}
@php
    $id ??= $name;
    $current = old($name, $value);
    $extra = $attributes->merge(['id' => $id, 'name' => $name])->merge($errors->has($name) ? ['aria-invalid' => 'true', 'aria-describedby' => "$id-error"] : []);
@endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    @if ($options !== null)
        <select {{ $extra }}>
            @if ($empty !== null) <option value="">{{ $empty }}</option> @endif
            @foreach ($options as $key => $text)
                <option value="{{ $key }}" @selected((string) $current === (string) $key)>{{ $text }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea {{ $extra }}>{{ $current }}</textarea>
    @else
        <input type="{{ $type }}" value="{{ $current }}" {{ $extra }}>
    @endif
    @if ($hint) <small>{{ $hint }}</small> @endif
    @error($name) <p class="error" id="{{ $id }}-error">{{ $message }}</p> @enderror
</div>

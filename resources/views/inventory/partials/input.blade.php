{{-- name, label, value; optional: type, required, attributes (array), hint --}}
<div>
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type ?? 'text' }}" value="{{ old($name, $value ?? '') }}"
        @required($required ?? false) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        @foreach ($attributes ?? [] as $key => $setting) {{ $key }}="{{ $setting }}" @endforeach>
    @isset($hint)<p class="mt-1 text-sm">{{ $hint }}</p>@endisset
    @error($name)<p class="mt-1 text-sm text-red-800!" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>

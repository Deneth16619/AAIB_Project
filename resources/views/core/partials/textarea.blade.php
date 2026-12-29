{{-- name, label, value; optional: required --}}
<div>
    <label for="{{ $name }}">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="3" class="w-full rounded border border-[#8a9d97] bg-white px-3 py-2"
        @required($required ?? false) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>{{ old($name, $value ?? '') }}</textarea>
    @error($name)<p class="mt-1 text-sm text-red-800!" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>

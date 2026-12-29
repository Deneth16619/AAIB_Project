{{-- name, label, options (value => text), value; optional: empty (text of the empty choice), required --}}
<div>
    <label for="{{ $name }}">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" class="w-full rounded border border-[#8a9d97] bg-white px-3 py-2"
        @required($required ?? false) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
        @isset($empty)<option value="">{{ $empty }}</option>@endisset
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) old($name, $value ?? '') === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @error($name)<p class="mt-1 text-sm text-red-800!" id="{{ $name }}-error">{{ $message }}</p>@enderror
</div>

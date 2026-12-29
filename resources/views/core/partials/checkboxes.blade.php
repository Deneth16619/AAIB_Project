{{-- name, legend, options (id => text), checked (ids); optional: disabled (ids) --}}
@php $chosen = array_map('strval', (array) old($name, old('_token') ? [] : $checked)); @endphp

<fieldset class="mt-4">
    <legend class="font-medium">{{ $legend }}</legend>
    @foreach ($options as $id => $text)
        <label class="mt-1 mb-0 flex items-center gap-2 font-normal">
            <input class="w-auto" type="checkbox" name="{{ $name }}[]" value="{{ $id }}" @checked(in_array((string) $id, $chosen, true))>
            {{ $text }}
        </label>
    @endforeach
    @foreach ([$name, "$name.*"] as $key)
        @error($key)<p class="mt-1 text-sm text-red-800!">{{ $message }}</p>@enderror
    @endforeach
</fieldset>

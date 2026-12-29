@props(['name', 'label', 'url', 'connected' => true, 'value' => null, 'text' => null, 'hint' => null, 'missing' => null, 'required' => false])
{{-- Search field for an asset or item. The hidden input holds the id. --}}
<div class="field">
    <label for="{{ $name }}-text">{{ $label }}</label>
    @if ($connected)
        {{-- After a failed form only the id is known, so the search starts again rather than showing a wrong name. --}}
        <div class="picker" data-picker="{{ $url }}">
            <input id="{{ $name }}-text" type="text" value="{{ $errors->any() ? '' : $text }}" autocomplete="off" placeholder="Type at least 2 letters" data-picker-text @required($required)>
            <input type="hidden" name="{{ $name }}" value="{{ $errors->any() ? '' : $value }}">
        </div>
        @if ($hint) <small>{{ $hint }}</small> @endif
    @else
        <input id="{{ $name }}-text" type="text" value="{{ $missing }}" disabled>
        @if ($value) <input type="hidden" name="{{ $name }}" value="{{ $value }}"> @endif
    @endif
    @error($name) <p class="error">{{ $message }}</p> @enderror
</div>

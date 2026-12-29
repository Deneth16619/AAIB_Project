@php($rules = config('ticketing.attachments'))
<div class="field">
    <label for="attachments">Photos or documents</label>
    <input id="attachments" name="attachments[]" type="file" multiple accept="{{ collect($rules['types'])->keys()->map(fn ($e) => ".$e")->join(',') }}">
    <small>Up to {{ $rules['max_files'] }} files, {{ round($rules['max_kilobytes'] / 1024) }} MB each: {{ strtoupper(implode(', ', array_keys($rules['types']))) }}</small>
</div>

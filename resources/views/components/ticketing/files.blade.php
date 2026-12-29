@props(['files'])
@if ($files->isNotEmpty())
    <div class="files">
        @foreach ($files as $file)
            <a href="{{ route('ticketing.attachments.show', $file) }}"><i data-lucide="paperclip"></i> {{ $file->original_name }} <span class="muted">{{ $file->size() }}</span></a>
        @endforeach
    </div>
@endif

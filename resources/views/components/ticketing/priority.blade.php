@props(['priority'])
<span class="priority p-{{ $priority->value }}"><i data-lucide="{{ $priority->icon() }}"></i>{{ $priority->label() }}</span>

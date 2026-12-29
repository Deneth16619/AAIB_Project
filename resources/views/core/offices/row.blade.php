<div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#d8e0dd] py-3">
    <div>
        <strong class="font-semibold">{{ $office->name }}</strong> ({{ $office->code }})
        <div class="text-sm text-[#586b66]">
            {{ $office->type->name }} office{{ $showParent && $office->parent ? " under {$office->parent->name}" : '' }},
            {{ $office->departments_count }} {{ Str::plural('department', $office->departments_count) }},
            {{ $office->users_count }} {{ Str::plural('user', $office->users_count) }}@unless ($office->is_active), <strong>inactive</strong>@endunless
        </div>
    </div>
    @can('offices.manage')
        <div class="flex gap-2">
            <a class="btn" href="{{ route('core.offices.edit', $office) }}" aria-label="Edit {{ $office->name }}">Edit</a>
            @unless ($office->type === App\Enums\OfficeType::Head && $office->is_active)
                @include('core.partials.status-button', ['action' => route('core.offices.status', $office), 'active' => $office->is_active, 'name' => $office->name])
            @endunless
        </div>
    @endcan
</div>

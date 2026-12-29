@extends('ticketing.layout')

@section('title', 'Maintenance')

@section('actions')
    @can('create', App\Models\Ticketing\MaintenanceRecord::class)
        <a class="btn" href="{{ route('ticketing.maintenance.create') }}"><i data-lucide="wrench"></i> New maintenance request</a>
    @endcan
    <a class="btn" href="{{ route('ticketing.schedules.index') }}"><i data-lucide="calendar-clock"></i> Schedule</a>
@endsection

@section('desk')
    @foreach (['overdue' => $overdue, 'upcoming' => $upcoming] as $kind => $items)
        @if ($items->isNotEmpty())
            <section class="card">
                <h2 @class(['late' => $kind === 'overdue'])><i data-lucide="{{ $kind === 'overdue' ? 'triangle-alert' : 'clock' }}"></i> {{ ucfirst($kind) }} maintenance</h2>
                <div class="table-wrap">
                    <table>
                        <tbody>
                            @foreach ($items as $schedule)
                                <tr>
                                    <td>{{ $schedule->title }}</td>
                                    <td>{{ $schedule->technician?->name ?? 'Nobody yet' }}</td>
                                    <td class="nowrap">Due {{ $schedule->next_due_date->format('j M Y') }}</td>
                                    <td class="num">@can('start', $schedule)<form method="POST" action="{{ route('ticketing.schedules.start', $schedule) }}">@csrf<button class="btn">Open work</button></form>@endcan</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endforeach

    <div class="stats">
        <x-ticketing.stat label="Open work" :value="(int) $summary['open']" />
        <x-ticketing.stat label="Completed" :value="(int) $summary['completed']" />
        <x-ticketing.stat label="Preventive" :value="(int) $summary['preventive']" />
        <x-ticketing.stat label="Total cost (LKR)" :value="number_format($summary['cost'], 2)" />
    </div>

    <form class="card filters" method="GET">
        <div><label for="q">Number or title</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></div>
        <div>
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">Any</option>
                <option value="open" @selected(($filters['status'] ?? '') === 'open')>All open</option>
                @foreach (App\Enums\Ticketing\MaintenanceStatus::cases() as $case)
                    <option value="{{ $case->value }}" @selected(($filters['status'] ?? '') === $case->value)>{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="actions" style="flex: 0 0 auto"><button class="btn"><i data-lucide="search"></i> Search</button></div>
    </form>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Work</th><th>Status</th><th>Asset</th><th>Technician</th><th>Planned</th><th class="num">Cost (LKR)</th></tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td><a class="text-link" href="{{ route('ticketing.maintenance.show', $record) }}">{{ $record->title }}</a><div class="muted small">{{ $record->record_no }}, {{ $record->type }}</div></td>
                            <td><x-ticketing.status :status="$record->status" /></td>
                            <td>{{ $record->asset_id ? ($assets[$record->asset_id] ?? null)?->label() ?? "#{$record->asset_id}" : 'None' }}</td>
                            <td>{{ $record->technician?->name ?? 'Nobody yet' }}</td>
                            <td class="nowrap">{{ $record->scheduled_date?->format('j M Y') ?? 'No date' }}</td>
                            <td class="num">{{ number_format($record->totalCost(), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="6">No maintenance work found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $records->links() }}</div>
    </section>
@endsection

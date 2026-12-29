@extends('ticketing.layout')

@section('title', 'Maintenance schedule')

@section('actions')
    @can('create', App\Models\Ticketing\MaintenanceSchedule::class)
        <a class="btn" href="{{ route('ticketing.schedules.create') }}"><i data-lucide="calendar-clock"></i> New schedule</a>
    @endcan
@endsection

@section('desk')
    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Work</th><th>Repeats</th><th>Asset</th><th>Technician</th><th>Next due</th><th>Last done</th><th></th></tr></thead>
                <tbody>
                    @forelse ($schedules as $schedule)
                        <tr>
                            <td>{{ $schedule->title }}<div class="muted small">{{ $schedule->office?->name }}</div></td>
                            <td>{{ $schedule->frequency->describe($schedule->interval_count) }}</td>
                            <td>{{ $schedule->asset_id ? ($assets[$schedule->asset_id] ?? null)?->label() ?? "#{$schedule->asset_id}" : 'None' }}</td>
                            <td>{{ $schedule->technician?->name ?? 'Nobody yet' }}</td>
                            <td class="nowrap">
                                @if (! $schedule->is_active)
                                    <span class="badge">Paused</span>
                                @else
                                    {{ $schedule->next_due_date->format('j M Y') }}
                                    @if ($schedule->isOverdue()) <span class="badge s-overdue">Overdue</span> @elseif ($schedule->isUpcoming()) <span class="badge s-pending">Upcoming</span> @endif
                                @endif
                            </td>
                            <td class="nowrap">{{ $schedule->last_completed_date?->format('j M Y') ?? 'Never' }}</td>
                            <td>
                                <div class="actions">
                                    @can('start', $schedule)<form method="POST" action="{{ route('ticketing.schedules.start', $schedule) }}">@csrf<button class="btn">Open work</button></form>@endcan
                                    @can('update', $schedule)
                                        <a class="btn" href="{{ route('ticketing.schedules.edit', $schedule) }}">Edit</a>
                                        <form method="POST" action="{{ route('ticketing.schedules.toggle', $schedule) }}">@csrf<button class="btn">{{ $schedule->is_active ? 'Pause' : 'Resume' }}</button></form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="7">No maintenance is scheduled.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $schedules->links() }}</div>
    </section>
@endsection

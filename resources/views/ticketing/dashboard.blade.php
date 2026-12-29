@extends('ticketing.layout')

@section('title', 'Service desk')

@section('desk')
    @php($list = fn (string $status) => route('ticketing.tickets.index', ['status' => $status]))
    <div class="stats">
        <x-ticketing.stat label="Open" :value="$summary['open']" :href="$list('open')" />
        <x-ticketing.stat label="Pending" :value="$summary['pending']" :href="$list('pending')" />
        <x-ticketing.stat label="Overdue" :value="$summary['overdue']" :href="$list('overdue')" alert />
        <x-ticketing.stat label="Critical and open" :value="$summary['critical']" :href="route('ticketing.tickets.index', ['status' => 'open', 'priority' => 'critical'])" alert />
        <x-ticketing.stat label="Resolved" :value="$summary['resolved']" />
        <x-ticketing.stat label="All tickets" :value="$summary['total']" :href="route('ticketing.tickets.index')" />
    </div>

    <section class="card">
        <h2>Next by target time</h2>
        <x-ticketing.ticket-table :tickets="$attention" empty="No open tickets." />
    </section>

    @if ($summary['total'])
        <div class="cols even">
            <section class="card">
                <h2>Last 14 days</h2>
                <div class="chart">
                    <canvas role="img" aria-label="Tickets created and resolved per day. The table below has the figures." data-chart="{{ json_encode([
                        'type' => 'line',
                        'labels' => array_map(fn ($day) => Carbon\Carbon::parse($day)->format('j M'), array_keys($trend)),
                        'series' => [['name' => 'Created', 'data' => array_column($trend, 'created')], ['name' => 'Resolved', 'data' => array_column($trend, 'resolved')]],
                    ]) }}"></canvas>
                </div>
                <details class="action">
                    <summary>Show as table</summary>
                    <table>
                        <thead><tr><th>Day</th><th class="num">Created</th><th class="num">Resolved</th></tr></thead>
                        <tbody>
                            @foreach ($trend as $day => $row)
                                <tr><td>{{ $day }}</td><td class="num">{{ $row['created'] }}</td><td class="num">{{ $row['resolved'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </details>
            </section>
            <section class="card">
                <h2>Tickets by category</h2>
                <div class="chart">
                    <canvas role="img" aria-label="{{ $categories->map(fn ($c) => "{$c['label']}: {$c['total']}")->join(', ') }}" data-chart="{{ json_encode([
                        'type' => 'bar',
                        'labels' => $categories->pluck('label'),
                        'series' => [['name' => 'Tickets', 'data' => $categories->pluck('total')]],
                    ]) }}"></canvas>
                </div>
            </section>
        </div>
    @endif

    @if ($schedules?->isNotEmpty())
        <section class="card">
            <div class="card-head"><h2>Next maintenance</h2><a class="text-link" href="{{ route('ticketing.schedules.index') }}">Full schedule</a></div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Work</th><th>Technician</th><th>Due</th></tr></thead>
                    <tbody>
                        @foreach ($schedules as $schedule)
                            <tr>
                                <td>{{ $schedule->title }}</td>
                                <td>{{ $schedule->technician?->name ?? 'Nobody yet' }}</td>
                                <td @class(['nowrap', 'late' => $schedule->isOverdue()])>{{ $schedule->next_due_date->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@endsection

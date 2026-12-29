@extends('ticketing.layout')

@section('title', 'Ticket reports')

@section('actions')
    <button class="btn" type="button" data-print><i data-lucide="printer"></i> Print</button>
@endsection

@section('desk')
    @php
        $hours = fn ($value) => $value === null ? 'No data' : number_format($value, 1);
        $query = array_filter($filters);
    @endphp
    <form class="card filters" method="GET">
        <div><label for="from">Created from</label><input id="from" name="from" type="date" value="{{ $filters['from'] ?? '' }}"></div>
        <div><label for="to">Created until</label><input id="to" name="to" type="date" value="{{ $filters['to'] ?? '' }}"></div>
        @foreach (['office_id' => ['Office', $officeNames], 'category_id' => ['Category (tickets only)', $categoryNames]] as $name => [$label, $options])
            <div>
                <label for="{{ $name }}">{{ $label }}</label>
                <select id="{{ $name }}" name="{{ $name }}">
                    <option value="">All</option>
                    @foreach ($options as $key => $text)
                        <option value="{{ $key }}" @selected((string) ($filters[$name] ?? '') === (string) $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="actions" style="flex: 0 0 auto"><button class="btn">Show</button>@if ($query)<a class="text-link small" href="{{ route('ticketing.reports.index') }}">Clear</a>@endif</div>
    </form>

    <div class="stats">
        <x-ticketing.stat label="Total tickets" :value="$summary['total']" />
        <x-ticketing.stat label="Open" :value="$summary['open']" />
        <x-ticketing.stat label="Pending" :value="$summary['pending']" />
        <x-ticketing.stat label="Resolved or closed" :value="$summary['resolved']" />
        <x-ticketing.stat label="Overdue" :value="$summary['overdue']" alert />
        <x-ticketing.stat label="Average hours to resolve" :value="$hours($summary['hours'])" />
    </div>

    @foreach (['categories' => $categories, 'offices' => $offices, 'officers' => $officers] as $report => $rows)
        <section class="card">
            <div class="card-head">
                <h2>{{ App\Services\Ticketing\ReportService::REPORTS[$report] }}</h2>
                <a class="btn no-print" href="{{ route('ticketing.reports.export', [$report] + $query) }}"><i data-lucide="download"></i> CSV</a>
            </div>
            @if ($report === 'categories' && $rows->isNotEmpty())
                <div class="chart mb-4"><canvas role="img" aria-label="Tickets by category. The table below has the figures." data-chart="{{ json_encode(['type' => 'bar', 'labels' => $rows->pluck('label'), 'series' => [['name' => 'Tickets', 'data' => $rows->pluck('total')]]]) }}"></canvas></div>
            @endif
            <div class="table-wrap">
                <table>
                    <thead><tr><th>{{ ['categories' => 'Category', 'offices' => 'Office', 'officers' => 'Officer'][$report] }}</th><th class="num">Total</th><th class="num">Open</th><th class="num">Pending</th><th class="num">Overdue</th><th class="num">Resolved</th><th class="num">Hours to resolve</th>@if ($report === 'officers')<th class="num">Rating of 5</th>@endif</tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td>{{ $row['label'] }}</td>
                                @foreach (['total', 'open', 'pending', 'overdue', 'resolved'] as $key) <td class="num">{{ $row[$key] }}</td> @endforeach
                                <td class="num">{{ $hours($row['hours']) }}</td>
                                @if ($report === 'officers') <td class="num">{{ $row['rating'] ?? 'None' }}</td> @endif
                            </tr>
                        @empty
                            <tr><td class="empty" colspan="8">No tickets in this selection.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach

    <section class="card">
        <div class="card-head">
            <h2>Maintenance</h2>
            <span class="actions no-print">
                <a class="btn" href="{{ route('ticketing.reports.export', ['maintenance'] + $query) }}"><i data-lucide="download"></i> Work CSV</a>
                <a class="btn" href="{{ route('ticketing.reports.export', ['parts'] + $query) }}"><i data-lucide="download"></i> Parts CSV</a>
            </span>
        </div>
        <dl class="facts mb-4">
            <div><dt>Requests</dt><dd>{{ (int) $maintenance['total'] }}</dd></div>
            <div><dt>Open</dt><dd>{{ (int) $maintenance['open'] }}</dd></div>
            <div><dt>Completed</dt><dd>{{ (int) $maintenance['completed'] }}</dd></div>
            @foreach (['labour' => 'Labour', 'parts' => 'Parts', 'other' => 'Other', 'cost' => 'Total cost'] as $key => $label)
                <div><dt>{{ $label }} (LKR)</dt><dd>{{ number_format($maintenance[$key], 2) }}</dd></div>
            @endforeach
        </dl>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Completed work</th><th>Asset</th><th>Technician</th><th>Completed</th><th class="num">Cost (LKR)</th></tr></thead>
                <tbody>
                    @forelse ($completed as $row)
                        <tr>
                            <td><a class="text-link" href="{{ route('ticketing.maintenance.show', $row['id']) }}">{{ $row['title'] }}</a><div class="muted small">{{ $row['record_no'] }}</div></td>
                            <td>{{ $row['asset'] ?: 'None' }}</td><td>{{ $row['technician'] }}</td><td class="nowrap">{{ $row['completed'] }}</td><td class="num">{{ number_format($row['cost'], 2) }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="5">No completed work in this selection.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($parts->isNotEmpty())
            <h3 class="mt-4">Spare parts used</h3>
            <table>
                <thead><tr><th>Part</th><th class="num">Quantity</th><th class="num">Cost (LKR)</th></tr></thead>
                <tbody>@foreach ($parts as $row)<tr><td>{{ $row['label'] }}</td><td class="num">{{ $row['quantity'] }}</td><td class="num">{{ number_format($row['cost'], 2) }}</td></tr>@endforeach</tbody>
            </table>
        @endif
    </section>
@endsection

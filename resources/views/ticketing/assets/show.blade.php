@extends('ticketing.layout')

@section('title', $asset?->label() ?? "Asset #$id")

@section('desk')
    <section class="card">
        <h2>Asset</h2>
        <dl class="facts">
            <div><dt>Serial number</dt><dd>{{ $asset?->serial ?? 'Not recorded' }}</dd></div>
            <div><dt>Condition</dt><dd>{{ $asset?->condition ?? 'Not recorded' }}</dd></div>
            <div><dt>Maintenance cost (LKR)</dt><dd>{{ number_format($records->sum(fn ($r) => $r->totalCost()), 2) }}</dd></div>
        </dl>
    </section>
    <section class="card">
        <h2>Repair history</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Work</th><th>Status</th><th>Technician</th><th>Parts used</th><th>Condition</th><th>Completed</th><th class="num">Cost (LKR)</th></tr></thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            <td><a class="text-link" href="{{ route('ticketing.maintenance.show', $record) }}">{{ $record->title }}</a><div class="muted small">{{ $record->record_no }}</div></td>
                            <td><x-ticketing.status :status="$record->status" /></td>
                            <td>{{ $record->technician?->name ?? 'Nobody yet' }}</td>
                            <td>{{ $record->parts->where('status', App\Enums\Ticketing\PartStatus::Issued)->map(fn ($p) => "{$p->quantity} × {$p->item_name}")->join(', ') ?: 'None' }}</td>
                            <td>{{ collect([$record->condition_before, $record->condition_after])->filter()->join(', then ') }}</td>
                            <td class="nowrap">{{ $record->completed_at?->format('j M Y') ?? 'Not yet' }}</td>
                            <td class="num">{{ number_format($record->totalCost(), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="7">No maintenance recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @if ($tickets->isNotEmpty())
        <section class="card">
            <h2>Tickets</h2>
            @foreach ($tickets as $ticket)
                <p class="mb-2"><a class="text-link" href="{{ route('ticketing.tickets.show', $ticket) }}">{{ $ticket->ticket_no }}: {{ $ticket->subject }}</a> <x-ticketing.status :status="$ticket->status" /></p>
            @endforeach
        </section>
    @endif
@endsection

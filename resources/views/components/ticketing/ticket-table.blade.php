@props(['tickets', 'empty' => 'No tickets here.'])
<div class="table-wrap">
    <table>
        <thead><tr><th>Ticket</th><th>Priority</th><th>Status</th><th>Requester</th><th>Assigned to</th><th>Target</th></tr></thead>
        <tbody>
            @forelse ($tickets as $ticket)
                <tr>
                    <td>
                        <a class="text-link" href="{{ route('ticketing.tickets.show', $ticket) }}">{{ $ticket->subject }}</a>
                        <div class="muted small">{{ $ticket->ticket_no }}, {{ $ticket->category->name }}</div>
                    </td>
                    <td><x-ticketing.priority :priority="$ticket->priority" /></td>
                    <td><x-ticketing.status :status="$ticket->status" /></td>
                    <td>{{ $ticket->requester->name }}</td>
                    <td>{{ $ticket->officer?->name ?? $ticket->assignedDepartment?->name ?? 'Nobody yet' }}</td>
                    <td class="nowrap">
                        @if ($ticket->status->isFinished())
                            <span class="muted">{{ $ticket->resolved_at?->format('j M Y') ?? '' }}</span>
                        @else
                            <span @class(['late' => $ticket->isOverdue()])>{{ $ticket->due_at?->format('j M, H:i') }}@if ($ticket->isOverdue()) <span class="small">overdue</span>@endif</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td class="empty" colspan="6">{{ $empty }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

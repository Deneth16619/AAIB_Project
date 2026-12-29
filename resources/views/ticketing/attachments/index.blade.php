@extends('ticketing.layout')

@section('title', 'Attachments')

@section('desk')
    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>File</th><th>Ticket</th><th>From</th><th>Time</th></tr></thead>
                <tbody>
                    @forelse ($attachments as $file)
                        <tr>
                            <td><x-ticketing.files :files="collect([$file])" /></td>
                            <td><a class="text-link" href="{{ route('ticketing.tickets.show', $file->ticket) }}">{{ $file->ticket->subject }}</a><div class="muted small">{{ $file->ticket->ticket_no }}</div></td>
                            <td>{{ $file->uploader->name }}</td>
                            <td class="nowrap">{{ $file->created_at->format('j M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="4">No attachments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $attachments->links() }}</div>
    </section>
@endsection

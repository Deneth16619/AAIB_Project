@extends('ticketing.layout')

@section('title', 'Comments')

@section('desk')
    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Comment</th><th>Ticket</th><th>From</th><th>Time</th></tr></thead>
                <tbody>
                    @forelse ($comments as $comment)
                        <tr>
                            <td>{{ Str::limit($comment->body, 160) ?: 'Files attached' }}</td>
                            <td><a class="text-link" href="{{ route('ticketing.tickets.show', $comment->ticket) }}">{{ $comment->ticket->subject }}</a><div class="muted small">{{ $comment->ticket->ticket_no }}</div></td>
                            <td>{{ $comment->user->name }}</td>
                            <td class="nowrap">{{ $comment->created_at->format('j M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty" colspan="4">No comments yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $comments->links() }}</div>
    </section>
@endsection

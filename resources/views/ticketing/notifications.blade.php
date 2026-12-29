@extends('ticketing.layout')

@section('title', 'Notifications')

@section('desk')
    <section class="card">
        <div class="card-head">
            <h2>Your notifications</h2>
            <form method="POST" action="{{ route('ticketing.notifications.read') }}">@csrf<button class="btn">Mark all as read</button></form>
        </div>
        <div class="table-wrap">
            <table>
                <tbody>
                    @forelse ($notifications as $item)
                        <tr @class(['is-unread' => ! $item->read_at])>
                            <td><a class="text-link" href="{{ route('ticketing.notifications.open', $item->id) }}">{{ $item->data['title'] }}</a>@unless ($item->read_at)<span class="sr-only"> (unread)</span>@endunless
                                <div class="muted small">{{ $item->data['body'] }}</div></td>
                            <td class="nowrap">{{ $item->created_at->diffForHumans() }}</td>
                        </tr>
                    @empty
                        <tr><td class="empty">Nothing yet. You will hear about your tickets here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $notifications->links() }}</div>
    </section>
@endsection

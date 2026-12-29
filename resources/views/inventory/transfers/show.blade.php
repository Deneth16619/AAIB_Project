@extends('layouts.app')

@section('title', "Transfer #{$transfer->id}")

@section('content')
    @include('inventory.partials.errors')

    <section class="card">
        <h2>{{ $transfer->status->label() }}</h2>
        <dl class="facts">
            <div><dt>From</dt><dd>{{ $transfer->fromOffice->name }}</dd></div>
            <div><dt>To</dt><dd>{{ $transfer->toOffice->name }}</dd></div>
            @if ($transfer->note)<div><dt>Note</dt><dd>{{ $transfer->note }}</dd></div>@endif
        </dl>
    </section>

    <section class="card">
        <h2>Items</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Item</th><th>Quantity</th></tr></thead>
                <tbody>
                    @foreach ($transfer->lines as $line)
                        <tr><td>{{ $line->item->name }} ({{ $line->item->code }})</td><td>{{ number_format($line->quantity) }} {{ $line->item->unit }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($canSend)
            <div class="mt-5 flex flex-wrap items-center gap-3">
                <form method="POST" action="{{ route('inventory.transfers.send', $transfer) }}">
                    @csrf
                    <button class="btn btn-primary" type="submit">Send transfer</button>
                </form>
                <form method="POST" action="{{ route('inventory.transfers.cancel', $transfer) }}">
                    @csrf
                    <button class="btn py-2" type="submit">Cancel transfer</button>
                </form>
            </div>
        @endif
        @if ($canReceive)
            <form class="mt-5" method="POST" action="{{ route('inventory.transfers.receive', $transfer) }}">
                @csrf
                <button class="btn btn-primary" type="submit">Confirm receipt</button>
            </form>
        @endif
    </section>

    <section class="card">
        <h2>History</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>What happened</th><th>By</th></tr></thead>
                <tbody>
                    @foreach ([
                        ['Created', $transfer->created_at, $transfer->creator],
                        ['Sent', $transfer->sent_at, $transfer->sender],
                        ['Received', $transfer->received_at, $transfer->receiver],
                        ['Cancelled', $transfer->cancelled_at, $transfer->canceller],
                    ] as [$event, $time, $user])
                        @if ($time)
                            <tr><td>{{ $time->format('Y-m-d H:i') }}</td><td>{{ $event }}</td><td>{{ $user?->name }}</td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <p><a class="btn" href="{{ route('inventory.transfers.index') }}">Back to transfers</a></p>
@endsection

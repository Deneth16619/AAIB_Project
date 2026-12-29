@extends('layouts.app')

@section('title', "Stock request #{$stockRequest->id}")

@section('content')
    @include('inventory.partials.errors')

    <section class="card">
        <h2>{{ $stockRequest->status->label() }}</h2>
        <dl class="facts">
            <div><dt>Requested by</dt><dd>{{ $stockRequest->requester->name }}, {{ $stockRequest->created_at->format('Y-m-d H:i') }}</dd></div>
            <div><dt>Office</dt><dd>{{ $stockRequest->office->name }}</dd></div>
            <div><dt>Purpose</dt><dd>{{ $stockRequest->purpose }}</dd></div>
            @if ($stockRequest->decider)
                <div><dt>{{ $stockRequest->status->value === 'rejected' ? 'Rejected by' : 'Approved by' }}</dt><dd>{{ $stockRequest->decider->name }}, {{ $stockRequest->decided_at->format('Y-m-d H:i') }}</dd></div>
            @endif
            @if ($stockRequest->decision_note)
                <div><dt>Decision note</dt><dd>{{ $stockRequest->decision_note }}</dd></div>
            @endif
            @if ($stockRequest->issuer)
                <div><dt>Issued by</dt><dd>{{ $stockRequest->issuer->name }}, {{ $stockRequest->issued_at->format('Y-m-d H:i') }}</dd></div>
            @endif
        </dl>
    </section>

    <section class="card">
        <h2>Items</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Item</th><th>Quantity</th>@if ($showStock)<th>In stock now</th>@endif</tr></thead>
                <tbody>
                    @foreach ($stockRequest->lines as $line)
                        <tr>
                            <td>{{ $line->item->name }} ({{ $line->item->code }})</td>
                            <td>{{ number_format($line->quantity) }} {{ $line->item->unit }}</td>
                            @if ($showStock)<td>{{ number_format($inStock[$line->inventory_item_id] ?? 0) }} {{ $line->item->unit }}</td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($canDecide)
            <form class="max-w-xl" method="POST" action="{{ route('inventory.stock-requests.decide', $stockRequest) }}">
                @csrf
                @include('inventory.partials.textarea', ['name' => 'decision_note', 'label' => 'Note (needed if you reject)'])
                <div class="mt-4 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit" name="decision" value="approve">Approve</button>
                    <button class="btn py-2" type="submit" name="decision" value="reject">Reject</button>
                </div>
            </form>
        @endif

        @if ($canIssue)
            <form class="mt-5" method="POST" action="{{ route('inventory.stock-requests.issue', $stockRequest) }}">
                @csrf
                <button class="btn btn-primary" type="submit">Issue items</button>
            </form>
        @endif
    </section>

    <p><a class="btn" href="{{ route('inventory.stock-requests.index') }}">Back to requests</a></p>
@endsection

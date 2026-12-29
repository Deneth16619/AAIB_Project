@extends('layouts.app')

@section('title', 'Stock requests')

@section('content')
    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('inventory.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => $statuses, 'value' => $status, 'empty' => 'All'])
                <button class="btn py-2" type="submit">Show</button>
            </form>
            @can('stock_requests.create')
                <a class="btn btn-primary" href="{{ route('inventory.stock-requests.create') }}">New request</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Request</th><th>Date</th><th>Office</th><th>Requested by</th><th>Purpose</th><th>Items</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($requests as $stockRequest)
                        <tr>
                            <td>#{{ $stockRequest->id }}</td>
                            <td class="whitespace-nowrap">{{ $stockRequest->created_at->format('Y-m-d') }}</td>
                            <td>{{ $stockRequest->office->name }}</td>
                            <td>{{ $stockRequest->requester->name }}</td>
                            <td>{{ $stockRequest->purpose }}</td>
                            <td>{{ $stockRequest->lines_count }}</td>
                            <td>{{ $stockRequest->status->label() }}</td>
                            <td><a class="btn" href="{{ route('inventory.stock-requests.show', $stockRequest) }}" aria-label="Open request {{ $stockRequest->id }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No stock requests found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $requests->links() }}</div>
    </section>
@endsection

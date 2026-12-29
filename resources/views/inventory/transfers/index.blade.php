@extends('layouts.app')

@section('title', 'Transfers')

@section('content')
    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('inventory.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => $statuses, 'value' => $status, 'empty' => 'All'])
                <button class="btn py-2" type="submit">Show</button>
            </form>
            @can('transfers.manage')
                <a class="btn btn-primary" href="{{ route('inventory.transfers.create') }}">New transfer</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Transfer</th><th>Date</th><th>From</th><th>To</th><th>Items</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($transfers as $transfer)
                        <tr>
                            <td>#{{ $transfer->id }}</td>
                            <td class="whitespace-nowrap">{{ $transfer->created_at->format('Y-m-d') }}</td>
                            <td>{{ $transfer->fromOffice->name }}</td>
                            <td>{{ $transfer->toOffice->name }}</td>
                            <td>{{ $transfer->lines_count }}</td>
                            <td>{{ $transfer->status->label() }}</td>
                            <td><a class="btn" href="{{ route('inventory.transfers.show', $transfer) }}" aria-label="Open transfer {{ $transfer->id }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No transfers found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $transfers->links() }}</div>
    </section>
@endsection

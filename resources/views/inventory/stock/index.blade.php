@extends('layouts.app')

@section('title', 'Stock')

@section('content')
    @if (! $office)
        <section class="card">
            <h2>No office set</h2>
            <p>Your account is not linked to an office, so there is no stock to show. Ask an administrator to set your office.</p>
        </section>
    @else
        <section class="card">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <form class="flex flex-wrap items-end gap-3" method="GET">
                    @include('inventory.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices->pluck('name', 'id'), 'value' => $office->id])
                    @include('inventory.partials.input', ['name' => 'q', 'label' => 'Name or code', 'value' => $search, 'type' => 'search'])
                    <button class="btn py-2" type="submit">Show</button>
                </form>
                <a class="btn py-2" href="{{ route('inventory.stock.history', ['office' => $office->id]) }}">Stock history</a>
            </div>
            <h2>{{ $office->name }}</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Code</th><th>Item</th><th>In stock</th><th>Reorder level</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse ($items as $item)
                            <tr>
                                <td>{{ $item->code }}</td>
                                <td>{{ $item->name }}</td>
                                <td>{{ number_format((int) $item->quantity) }} {{ $item->unit }}</td>
                                <td>{{ number_format($item->reorder_level) }}</td>
                                <td>
                                    <div class="flex flex-wrap gap-2">
                                        @can('stock.manage')
                                            @if ($office->is_active)
                                                @foreach (['receive' => 'Receive', 'issue' => 'Issue', 'adjust' => 'Adjust'] as $action => $label)
                                                    <a class="btn" href="{{ route('inventory.stock.create', ['action' => $action, 'office' => $office->id, 'item' => $item->id]) }}" aria-label="{{ $label }} {{ $item->name }}">{{ $label }}</a>
                                                @endforeach
                                            @endif
                                        @endcan
                                        <a class="btn" href="{{ route('inventory.stock.history', ['office' => $office->id, 'item' => $item->id]) }}" aria-label="History of {{ $item->name }}">History</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5">No items found.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $items->links() }}</div>
        </section>
    @endif
@endsection

@extends('layouts.app')

@section('title', "Item {$item->code}")

@section('content')
    <section class="card">
        <h2>{{ $item->name }}</h2>
        <dl class="facts">
            <div><dt>Status</dt><dd>{{ $item->is_active ? 'Active' : 'Inactive' }}</dd></div>
            <div><dt>Category</dt><dd>{{ $item->category->fullName() }}</dd></div>
            <div><dt>Unit</dt><dd>{{ $item->unit }}</dd></div>
            <div><dt>Reorder level</dt><dd>{{ number_format($item->reorder_level) }}</dd></div>
        </dl>
        @if ($item->description)<p class="mt-3">{{ $item->description }}</p>@endif
        @can('items.manage')<a class="btn mt-5" href="{{ route('inventory.items.edit', $item) }}">Edit item</a>@endcan
    </section>

    @can('stock.view')
        <section class="card">
            <h2>Stock</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Office</th><th>In stock</th><th>Actions</th></tr></thead>
                    <tbody>
                        @forelse ($stock as $row)
                            <tr>
                                <td>{{ $row->office->name }}</td>
                                <td>{{ number_format($row->quantity) }} {{ $item->unit }}</td>
                                <td><a class="btn" href="{{ route('inventory.stock.history', ['office' => $row->office_id, 'item' => $item->id]) }}" aria-label="History at {{ $row->office->name }}">History</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="3">This item has never been in stock in your office.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endcan

    <p><a class="btn" href="{{ route('inventory.items.index') }}">Back to items</a></p>
@endsection

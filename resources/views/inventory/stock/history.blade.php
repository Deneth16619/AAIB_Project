@extends('layouts.app')

@section('title', 'Stock history')

@section('content')
    <section class="card">
        <form class="mb-4 flex flex-wrap items-end gap-3" method="GET">
            @include('inventory.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices, 'value' => $filters['office'], 'empty' => 'All my offices'])
            @include('inventory.partials.select', ['name' => 'item', 'label' => 'Item', 'options' => $items, 'value' => $filters['item'], 'empty' => 'All items'])
            @include('inventory.partials.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $filters['type'], 'empty' => 'All types'])
            @include('inventory.partials.input', ['name' => 'from', 'label' => 'From', 'value' => $filters['from'], 'type' => 'date'])
            @include('inventory.partials.input', ['name' => 'to', 'label' => 'To', 'value' => $filters['to'], 'type' => 'date'])
            <button class="btn py-2" type="submit">Show</button>
            <a class="btn py-2" href="{{ route('inventory.stock.index', array_filter(['office' => $filters['office']])) }}">Back to stock</a>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>Office</th><th>Item</th><th>Type</th><th>Change</th><th>Balance</th><th>By</th><th>Note</th></tr></thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr>
                            <td class="whitespace-nowrap">{{ $transaction->created_at->format('Y-m-d H:i') }}</td>
                            <td>{{ $transaction->office->name }}</td>
                            <td>{{ $transaction->item->name }}</td>
                            <td>{{ $transaction->type->label() }}</td>
                            <td>{{ $transaction->quantity > 0 ? '+' : '' }}{{ number_format($transaction->quantity) }}</td>
                            <td>{{ number_format($transaction->balance_after) }}</td>
                            <td>{{ $transaction->user->name }}</td>
                            <td>{{ $transaction->note }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No stock changes found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $transactions->links() }}</div>
    </section>
@endsection

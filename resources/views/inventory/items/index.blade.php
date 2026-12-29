@extends('layouts.app')

@section('title', 'Items')

@section('content')
    @include('inventory.partials.status-error')

    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('inventory.partials.input', ['name' => 'q', 'label' => 'Name or code', 'value' => $filters['q'], 'type' => 'search'])
                @include('inventory.partials.select', ['name' => 'category', 'label' => 'Category', 'options' => $categories, 'value' => $filters['category'], 'empty' => 'All categories'])
                @include('inventory.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => ['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'], 'value' => $filters['status']])
                <button class="btn py-2" type="submit">Search</button>
            </form>
            @can('items.manage')
                <a class="btn btn-primary" href="{{ route('inventory.items.create') }}">Add item</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Unit</th><th>Reorder level</th><th>Status</th>@can('items.manage')<th>Actions</th>@endcan</tr></thead>
                <tbody>
                    @forelse ($items as $item)
                        <tr>
                            <td><a class="underline underline-offset-4" href="{{ route('inventory.items.show', $item) }}">{{ $item->code }}</a></td>
                            <td>{{ $item->name }}</td>
                            <td>{{ $item->category->fullName() }}</td>
                            <td>{{ $item->unit }}</td>
                            <td>{{ number_format($item->reorder_level) }}</td>
                            <td>{{ $item->is_active ? 'Active' : 'Inactive' }}</td>
                            @can('items.manage')
                                <td>
                                    <div class="flex gap-2">
                                        <a class="btn" href="{{ route('inventory.items.edit', $item) }}" aria-label="Edit {{ $item->name }}">Edit</a>
                                        @include('inventory.partials.status-button', ['action' => route('inventory.items.status', $item), 'active' => $item->is_active, 'name' => $item->name])
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="7">No items found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $items->links() }}</div>
    </section>
@endsection

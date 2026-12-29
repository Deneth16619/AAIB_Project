@extends('layouts.app')

@section('title', 'Categories')

@section('content')
    @include('inventory.partials.status-error')

    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('inventory.partials.input', ['name' => 'q', 'label' => 'Search', 'value' => $search, 'type' => 'search'])
                <button class="btn py-2" type="submit">Search</button>
            </form>
            @can('categories.manage')
                <a class="btn btn-primary" href="{{ route('inventory.categories.create') }}">Add category</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Category</th><th>Description</th><th>Items</th><th>Status</th>@can('categories.manage')<th>Actions</th>@endcan</tr></thead>
                <tbody>
                    @forelse ($categories as $category)
                        <tr>
                            <td @class(['pl-6' => $category->parent, 'font-semibold' => ! $category->parent])>{{ $category->fullName() }}</td>
                            <td>{{ $category->description }}</td>
                            <td>{{ $category->items_count }}</td>
                            <td>{{ $category->is_active ? 'Active' : 'Inactive' }}</td>
                            @can('categories.manage')
                                <td>
                                    <div class="flex gap-2">
                                        <a class="btn" href="{{ route('inventory.categories.edit', $category) }}" aria-label="Edit {{ $category->name }}">Edit</a>
                                        @include('inventory.partials.status-button', ['action' => route('inventory.categories.status', $category), 'active' => $category->is_active, 'name' => $category->name])
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="5">{{ $search ? 'No categories match your search.' : 'No categories yet.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

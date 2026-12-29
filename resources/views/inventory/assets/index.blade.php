@extends('layouts.app')

@section('title', 'Assets')

@section('content')
    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('inventory.partials.input', ['name' => 'q', 'label' => 'Name, code or serial', 'value' => $filters['q'], 'type' => 'search'])
                @include('inventory.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices, 'value' => $filters['office'], 'empty' => 'All my offices'])
                @include('inventory.partials.select', ['name' => 'category', 'label' => 'Category', 'options' => $categories, 'value' => $filters['category'], 'empty' => 'All categories'])
                @include('inventory.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => $statuses, 'value' => $filters['status'], 'empty' => 'All'])
                <button class="btn py-2" type="submit">Search</button>
            </form>
            @can('assets.manage')
                <a class="btn btn-primary" href="{{ route('inventory.assets.create') }}">Register asset</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Code</th><th>Name</th><th>Category</th><th>Office</th><th>Status</th><th>Assigned to</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($assets as $asset)
                        <tr>
                            <td>{{ $asset->code }}</td>
                            <td>{{ $asset->name }}</td>
                            <td>{{ $asset->category->fullName() }}</td>
                            <td>{{ $asset->office->name }}</td>
                            <td>{{ $asset->status->label() }}</td>
                            <td>{{ $asset->activeAssignment?->user->name }}</td>
                            <td><a class="btn" href="{{ route('inventory.assets.show', $asset) }}" aria-label="Open {{ $asset->code }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No assets found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $assets->links() }}</div>
    </section>
@endsection

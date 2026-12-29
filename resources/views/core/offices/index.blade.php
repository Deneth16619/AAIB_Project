@extends('layouts.app')

@section('title', 'Offices')

@section('content')
    @include('core.partials.status-error')

    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('core.partials.input', ['name' => 'q', 'label' => 'Name or code', 'value' => $filters['q'], 'type' => 'search'])
                @include('core.partials.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $filters['type'], 'empty' => 'All types'])
                @include('core.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => ['active' => 'Active', 'inactive' => 'Inactive'], 'value' => $filters['status'], 'empty' => 'All'])
                <button class="btn py-2" type="submit">Search</button>
                @if (! $childrenOf)
                    <a class="btn py-2" href="{{ route('core.offices.index') }}">Show tree</a>
                @endif
            </form>
            @can('offices.manage')
                <a class="btn btn-primary" href="{{ route('core.offices.create') }}">Add office</a>
            @endcan
        </div>

        @if ($offices->isEmpty())
            <p>No offices found.</p>
        @elseif ($childrenOf)
            <ul>
                @foreach ($childrenOf[0] ?? [] as $office)
                    @include('core.offices.node', ['office' => $office])
                @endforeach
            </ul>
        @else
            <ul>
                @foreach ($offices as $office)
                    <li>@include('core.offices.row', ['office' => $office, 'showParent' => true])</li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection

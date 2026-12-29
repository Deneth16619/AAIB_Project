@extends('layouts.app')

@section('title', "Asset {$asset->code}")

@section('content')
    <section class="card">
        <h2>{{ $asset->name }}</h2>
        <dl class="facts">
            <div><dt>Status</dt><dd>{{ $asset->status->label() }}</dd></div>
            <div><dt>Assigned to</dt><dd>{{ $asset->activeAssignment?->user->name ?? 'Nobody' }}</dd></div>
            <div><dt>Office</dt><dd>{{ $asset->office->name }}</dd></div>
            <div><dt>Category</dt><dd>{{ $asset->category->fullName() }}</dd></div>
            <div><dt>Serial number</dt><dd>{{ $asset->serial_no ?? 'Not set' }}</dd></div>
            <div><dt>Purchased</dt><dd>{{ $asset->purchase_date?->format('Y-m-d') ?? 'Not set' }}</dd></div>
            <div><dt>Cost</dt><dd>{{ $asset->purchase_cost !== null ? number_format((float) $asset->purchase_cost, 2) : 'Not set' }}</dd></div>
            <div><dt>Warranty until</dt><dd>{{ $asset->warranty_until?->format('Y-m-d') ?? 'Not set' }}</dd></div>
        </dl>
        @if ($asset->description)<p class="mt-3">{{ $asset->description }}</p>@endif

        @php
            $free = ! $asset->activeAssignment && ! $asset->openMaintenance;
            $actions = array_filter([
                'assign' => $free && auth()->user()->can('assets.manage') ? 'Assign' : null,
                'return' => $asset->activeAssignment && auth()->user()->can('assets.manage') ? 'Return' : null,
                'transfer' => $free && auth()->user()->can('assets.manage') ? 'Transfer' : null,
                'maintenance' => ! $asset->openMaintenance && auth()->user()->can('assets.maintain') ? 'Start maintenance' : null,
                'complete' => $asset->openMaintenance && auth()->user()->can('assets.maintain') ? 'Complete maintenance' : null,
                'document' => auth()->user()->can('assets.manage') ? 'Add document' : null,
            ]);
        @endphp
        <div class="mt-5 flex flex-wrap gap-2">
            @foreach ($actions as $action => $label)
                <a class="btn" href="{{ route("inventory.assets.$action.form", $asset) }}">{{ $label }}</a>
            @endforeach
            @can('assets.manage')<a class="btn" href="{{ route('inventory.assets.edit', $asset) }}">Edit details</a>@endcan
        </div>
    </section>

    <section class="card">
        <h2>Documents</h2>
        <ul class="links">
            @forelse ($asset->documents as $document)
                <li><a href="{{ route('inventory.assets.download', [$asset, $document]) }}">{{ $document->name }}</a> ({{ Number::fileSize($document->size) }})</li>
            @empty
                <li>No documents yet.</li>
            @endforelse
        </ul>
    </section>

    <section class="card">
        <h2>History</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>What happened</th><th>Details</th><th>By</th></tr></thead>
                <tbody>
                    @forelse ($history as [$time, $event, $detail, $by])
                        <tr><td class="whitespace-nowrap">{{ $time->format('Y-m-d H:i') }}</td><td>{{ $event }}</td><td>{{ $detail }}</td><td>{{ $by }}</td></tr>
                    @empty
                        <tr><td colspan="4">Nothing recorded yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <p><a class="btn" href="{{ route('inventory.assets.index') }}">Back to assets</a></p>
@endsection

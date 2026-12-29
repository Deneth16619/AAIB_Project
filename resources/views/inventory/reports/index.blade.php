@extends('layouts.app')

@section('title', 'Inventory reports')

@section('content')
    @include('inventory.partials.errors')

    <section class="card">
        <form class="flex flex-wrap items-end gap-3" method="GET">
            @include('inventory.partials.select', ['name' => 'report', 'label' => 'Report', 'options' => $reports, 'value' => $filters['report']])
            @include('inventory.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices, 'value' => $filters['office'], 'empty' => 'All my offices'])
            @include('inventory.partials.select', ['name' => 'category', 'label' => 'Category', 'options' => $categories, 'value' => $filters['category'], 'empty' => 'All categories'])
            @include('inventory.partials.input', ['name' => 'from', 'label' => 'From', 'value' => $filters['from'], 'type' => 'date'])
            @include('inventory.partials.input', ['name' => 'to', 'label' => 'To', 'value' => $filters['to'], 'type' => 'date'])
            <button class="btn py-2" type="submit">Show</button>
            <button class="btn btn-primary" type="submit" formaction="{{ route('inventory.reports.export') }}">Export CSV</button>
        </form>
        <p class="mt-3 text-sm">{{ $dateMeaning ? "From and To use $dateMeaning." : 'This report shows stock as it is now, so From and To are not used.' }}</p>
    </section>

    <section class="card">
        <h2>{{ $reports[$filters['report']] }}: {{ number_format($rows->total()) }} {{ Str::plural('row', $rows->total()) }}</h2>
        <div class="table-wrap">
            <table>
                <thead><tr>@foreach ($columns as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($rows as $row)
                        <tr>@foreach ($row as $value)<td>{{ $value }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($columns) }}">Nothing matches these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $rows->links() }}</div>
    </section>
@endsection

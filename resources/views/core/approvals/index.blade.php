@extends('layouts.app')

@section('title', 'Approvals')

@section('content')
    @include('core.partials.errors')

    @can('approvals.decide')
        <section class="card">
            <h2>Waiting for my decision</h2>
            @include('core.approvals.table', ['approvals' => $waiting, 'empty' => 'Nothing is waiting for you.'])
        </section>
    @endcan

    <section class="card">
        <h2>My requests</h2>
        @include('core.approvals.table', ['approvals' => $mine, 'empty' => 'You have not sent any requests.'])
    </section>

    <section class="card">
        <h2>History</h2>
        <form class="mb-4 flex flex-wrap items-end gap-3" method="GET">
            @include('core.partials.select', ['name' => 'status', 'label' => 'Result', 'options' => ['approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'], 'value' => $status, 'empty' => 'All'])
            <button class="btn py-2" type="submit">Show</button>
        </form>
        @include('core.approvals.table', ['approvals' => $history, 'empty' => 'No closed requests found.'])
    </section>
@endsection

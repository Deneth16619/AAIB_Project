@extends('layouts.app')

@section('title', 'New transfer')

@section('content')
    @include('inventory.partials.errors')

    <section class="card max-w-2xl">
        @if ($fromOffices->isEmpty())
            <p>Your account is not linked to an active office. Ask an administrator to set your office.</p>
        @elseif ($toOffices->count() < 2)
            <p>You need at least two active offices to make a transfer.</p>
        @elseif ($items->isEmpty())
            <p>There are no active items to transfer yet.</p>
        @else
            <form method="POST" action="{{ route('inventory.transfers.store') }}">
                @csrf
                @include('inventory.partials.select', ['name' => 'from_office_id', 'label' => 'From', 'options' => $fromOffices, 'value' => $fromOfficeId, 'required' => true])
                @include('inventory.partials.select', ['name' => 'to_office_id', 'label' => 'To', 'options' => $toOffices, 'empty' => 'Choose an office', 'required' => true])
                @include('inventory.partials.item-rows')
                @include('inventory.partials.textarea', ['name' => 'note', 'label' => 'Note (optional)'])
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">Create transfer</button>
                    <a class="btn py-2" href="{{ route('inventory.transfers.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection

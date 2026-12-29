@extends('layouts.app')

@section('title', 'New stock request')

@section('content')
    @include('inventory.partials.errors')

    <section class="card max-w-2xl">
        @if (! $office?->is_active)
            <p>Your account is not linked to an active office. Ask an administrator to set your office.</p>
        @elseif ($items->isEmpty())
            <p>There are no active items to request yet.</p>
        @else
            <p>This request is for {{ $office->name }}.</p>
            <form method="POST" action="{{ route('inventory.stock-requests.store') }}">
                @csrf
                @include('inventory.partials.input', ['name' => 'purpose', 'label' => 'What is it for?', 'required' => true, 'attributes' => ['maxlength' => 255]])
                @include('inventory.partials.item-rows')
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">Send request</button>
                    <a class="btn py-2" href="{{ route('inventory.stock-requests.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection

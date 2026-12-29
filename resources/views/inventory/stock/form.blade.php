@php
    [$title, $quantityLabel, $noteLabel] = match ($action->value) {
        'receive' => ['Receive stock', 'Quantity received', 'Note, such as supplier or invoice (optional)'],
        'issue' => ['Issue stock', 'Quantity issued', 'Note, such as who it was issued to (optional)'],
        'adjust' => ['Adjust stock', 'Quantity you counted', 'Reason'],
    };
@endphp

@extends('layouts.app')

@section('title', $title)

@section('content')
    <section class="card max-w-xl">
        @if ($offices->isEmpty())
            <p>Your account is not linked to an active office. Ask an administrator to set your office.</p>
        @elseif ($items->isEmpty())
            <p>There are no active items yet. Add an item first.</p>
        @else
            <form method="POST" action="{{ route('inventory.stock.store', $action) }}">
                @csrf
                @include('inventory.partials.select', ['name' => 'office_id', 'label' => 'Office', 'options' => $offices, 'value' => $officeId, 'required' => true])
                @include('inventory.partials.select', ['name' => 'inventory_item_id', 'label' => 'Item', 'options' => $items, 'value' => $itemId, 'empty' => 'Choose an item', 'required' => true])
                @include('inventory.partials.input', ['name' => 'quantity', 'label' => $quantityLabel, 'type' => 'number', 'required' => true, 'attributes' => ['min' => $action->value === 'adjust' ? 0 : 1, 'max' => 1000000, 'step' => 1]])
                @include('inventory.partials.textarea', ['name' => 'note', 'label' => $noteLabel, 'required' => $action->value === 'adjust'])
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">{{ $title }}</button>
                    <a class="btn py-2" href="{{ route('inventory.stock.index', array_filter(['office' => $officeId])) }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection

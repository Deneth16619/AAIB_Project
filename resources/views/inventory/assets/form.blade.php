@extends('layouts.app')

@section('title', $asset->exists ? "Edit asset {$asset->code}" : 'Register asset')

@section('content')
    <section class="card max-w-xl">
        @if (! $asset->exists && $offices->isEmpty())
            <p>Your account is not linked to an active office. Ask an administrator to set your office.</p>
        @elseif ($categories->isEmpty())
            <p>Add a category before you register assets.</p>
        @else
            <form method="POST" action="{{ $asset->exists ? route('inventory.assets.update', $asset) : route('inventory.assets.store') }}">
                @csrf
                @if ($asset->exists)
                    @method('PUT')
                @else
                    @include('inventory.partials.select', ['name' => 'office_id', 'label' => 'Office', 'options' => $offices, 'value' => $officeId, 'required' => true])
                @endif
                @include('inventory.partials.input', ['name' => 'code', 'label' => 'Asset code', 'value' => $asset->code, 'required' => true, 'attributes' => ['maxlength' => 30], 'hint' => 'Letters, numbers, - and _ only. For example LAP-001.'])
                @include('inventory.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $asset->name, 'required' => true, 'attributes' => ['maxlength' => 150]])
                @include('inventory.partials.select', ['name' => 'item_category_id', 'label' => 'Category', 'options' => $categories, 'value' => $asset->item_category_id, 'empty' => 'Choose a category', 'required' => true])
                @include('inventory.partials.input', ['name' => 'serial_no', 'label' => 'Serial number (optional)', 'value' => $asset->serial_no, 'attributes' => ['maxlength' => 100]])
                @include('inventory.partials.input', ['name' => 'purchase_date', 'label' => 'Purchase date (optional)', 'value' => $asset->purchase_date?->format('Y-m-d'), 'type' => 'date'])
                @include('inventory.partials.input', ['name' => 'purchase_cost', 'label' => 'Purchase cost (optional)', 'value' => $asset->purchase_cost, 'type' => 'number', 'attributes' => ['min' => 0, 'step' => '0.01']])
                @include('inventory.partials.input', ['name' => 'warranty_until', 'label' => 'Warranty until (optional)', 'value' => $asset->warranty_until?->format('Y-m-d'), 'type' => 'date'])
                @include('inventory.partials.textarea', ['name' => 'description', 'label' => 'Description (optional)', 'value' => $asset->description])
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">{{ $asset->exists ? 'Save asset' : 'Register asset' }}</button>
                    <a class="btn py-2" href="{{ $asset->exists ? route('inventory.assets.show', $asset) : route('inventory.assets.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection

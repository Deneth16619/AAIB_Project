@extends('layouts.app')

@section('title', $item->exists ? 'Edit item' : 'Add item')

@section('content')
    <section class="card max-w-xl">
        @if ($categories->isEmpty())
            <p>Add a category before you add items.</p>
            @can('categories.manage')
                <a class="btn btn-primary mt-4" href="{{ route('inventory.categories.create') }}">Add category</a>
            @endcan
        @else
            <form method="POST" action="{{ $item->exists ? route('inventory.items.update', $item) : route('inventory.items.store') }}">
                @csrf
                @if ($item->exists) @method('PUT') @endif
                @include('inventory.partials.input', ['name' => 'code', 'label' => 'Item code', 'value' => $item->code, 'required' => true, 'attributes' => ['maxlength' => 30], 'hint' => 'Letters, numbers, - and _ only. For example PAP-A4.'])
                @include('inventory.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $item->name, 'required' => true, 'attributes' => ['maxlength' => 150]])
                @include('inventory.partials.select', ['name' => 'item_category_id', 'label' => 'Category', 'options' => $categories, 'value' => $item->item_category_id, 'empty' => 'Choose a category', 'required' => true])
                @include('inventory.partials.input', ['name' => 'unit', 'label' => 'Unit', 'value' => $item->unit, 'required' => true, 'attributes' => ['maxlength' => 20], 'hint' => 'For example pcs, box or ream.'])
                @include('inventory.partials.input', ['name' => 'reorder_level', 'label' => 'Reorder level', 'value' => $item->reorder_level ?? 0, 'type' => 'number', 'required' => true, 'attributes' => ['min' => 0, 'max' => 1000000, 'step' => 1], 'hint' => 'You will be warned when an office has this many or fewer.'])
                @include('inventory.partials.textarea', ['name' => 'description', 'label' => 'Description (optional)', 'value' => $item->description])
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">Save item</button>
                    <a class="btn py-2" href="{{ route('inventory.items.index') }}">Cancel</a>
                </div>
            </form>
        @endif
    </section>
@endsection

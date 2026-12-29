@extends('layouts.app')

@section('title', $category->exists ? 'Edit category' : 'Add category')

@section('content')
    <section class="card max-w-xl">
        <form method="POST" action="{{ $category->exists ? route('inventory.categories.update', $category) : route('inventory.categories.store') }}">
            @csrf
            @if ($category->exists) @method('PUT') @endif
            @include('inventory.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $category->name, 'required' => true, 'attributes' => ['maxlength' => 100]])
            @include('inventory.partials.select', ['name' => 'parent_id', 'label' => 'Main category', 'options' => $parents, 'value' => $category->parent_id, 'empty' => 'None (this is a main category)'])
            @include('inventory.partials.textarea', ['name' => 'description', 'label' => 'Description (optional)', 'value' => $category->description])
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Save category</button>
                <a class="btn py-2" href="{{ route('inventory.categories.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

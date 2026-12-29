@extends('layouts.app')

@section('title', $office->exists ? 'Edit office' : 'Add office')

@section('content')
    <section class="card max-w-xl">
        <form method="POST" action="{{ $office->exists ? route('core.offices.update', $office) : route('core.offices.store') }}">
            @csrf
            @if ($office->exists) @method('PUT') @endif
            @include('core.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $office->name, 'required' => true, 'attributes' => ['maxlength' => 255]])
            @include('core.partials.input', ['name' => 'code', 'label' => 'Office code', 'value' => $office->code, 'required' => true, 'attributes' => ['maxlength' => 20], 'hint' => 'Letters, numbers, - and _ only. For example KDY.'])
            @include('core.partials.select', ['name' => 'type', 'label' => 'Type', 'options' => $types, 'value' => $office->type?->value, 'empty' => 'Choose a type', 'required' => true])
            @include('core.partials.select', ['name' => 'parent_id', 'label' => 'Under which office', 'options' => $parents, 'value' => $office->parent_id, 'empty' => 'None (head office only)'])
            <p class="mt-1 text-sm">A regional office is under the head office. A branch office is under a regional office.</p>
            @include('core.partials.input', ['name' => 'address', 'label' => 'Address (optional)', 'value' => $office->address, 'attributes' => ['maxlength' => 255]])
            @include('core.partials.input', ['name' => 'phone', 'label' => 'Phone (optional)', 'value' => $office->phone, 'type' => 'tel', 'attributes' => ['maxlength' => 30]])
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Save office</button>
                <a class="btn py-2" href="{{ route('core.offices.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

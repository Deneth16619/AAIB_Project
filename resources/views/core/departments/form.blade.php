@extends('layouts.app')

@section('title', $department->exists ? 'Edit department' : 'Add department')

@section('content')
    <section class="card max-w-xl">
        <form method="POST" action="{{ $department->exists ? route('core.departments.update', $department) : route('core.departments.store') }}">
            @csrf
            @if ($department->exists) @method('PUT') @endif
            @include('core.partials.select', ['name' => 'office_id', 'label' => 'Office', 'options' => $offices, 'value' => $department->office_id, 'empty' => 'Choose an office', 'required' => true])
            @include('core.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $department->name, 'required' => true, 'attributes' => ['maxlength' => 255]])
            @include('core.partials.input', ['name' => 'code', 'label' => 'Department code', 'value' => $department->code, 'required' => true, 'attributes' => ['maxlength' => 20], 'hint' => 'Letters, numbers, - and _ only. For example FIN.'])
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Save department</button>
                <a class="btn py-2" href="{{ route('core.departments.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

@php
    $title = [
        'assign' => 'Assign asset', 'return' => 'Return asset', 'transfer' => 'Transfer asset',
        'maintenance' => 'Start maintenance', 'complete' => 'Complete maintenance', 'document' => 'Add document',
    ][$action];
    $today = now()->format('Y-m-d');
@endphp

@extends('layouts.app')

@section('title', $title)

@section('content')
    @error('status')<p class="form-error mt-0!" role="alert">{{ $message }}</p>@enderror

    <section class="card max-w-xl">
        <h2>{{ $asset->code }}: {{ $asset->name }}</h2>
        <form method="POST" action="{{ route("inventory.assets.$action", $asset) }}" enctype="multipart/form-data">
            @csrf
            @switch($action)
                @case('assign')
                    @include('inventory.partials.select', ['name' => 'user_id', 'label' => 'Employee', 'options' => $employees, 'empty' => 'Choose an employee', 'required' => true])
                    @include('inventory.partials.textarea', ['name' => 'note', 'label' => 'Note (optional)'])
                    @break
                @case('return')
                    @include('inventory.partials.textarea', ['name' => 'note', 'label' => 'Condition or note (optional)'])
                    @break
                @case('transfer')
                    @include('inventory.partials.select', ['name' => 'to_office_id', 'label' => 'New office', 'options' => $offices, 'empty' => 'Choose an office', 'required' => true])
                    @include('inventory.partials.textarea', ['name' => 'note', 'label' => 'Note (optional)'])
                    @break
                @case('maintenance')
                    @include('inventory.partials.input', ['name' => 'problem', 'label' => 'Problem or work needed', 'required' => true, 'attributes' => ['maxlength' => 255]])
                    @include('inventory.partials.input', ['name' => 'vendor', 'label' => 'Repaired by (optional)', 'attributes' => ['maxlength' => 150]])
                    @include('inventory.partials.input', ['name' => 'started_on', 'label' => 'Start date', 'type' => 'date', 'value' => $today, 'required' => true, 'attributes' => ['max' => $today]])
                    @break
                @case('complete')
                    @include('inventory.partials.input', ['name' => 'result', 'label' => 'What was done', 'required' => true, 'attributes' => ['maxlength' => 255]])
                    @include('inventory.partials.input', ['name' => 'cost', 'label' => 'Cost (optional)', 'type' => 'number', 'attributes' => ['min' => 0, 'step' => '0.01']])
                    @include('inventory.partials.input', ['name' => 'completed_on', 'label' => 'Completion date', 'type' => 'date', 'value' => $today, 'required' => true, 'attributes' => ['max' => $today]])
                    @break
                @case('document')
                    @include('inventory.partials.input', ['name' => 'document', 'label' => 'File', 'type' => 'file', 'required' => true, 'attributes' => ['accept' => '.pdf,.jpg,.jpeg,.png'], 'hint' => 'PDF, JPG or PNG, up to 2 MB. Only people who can view this asset can open it.'])
                    @break
            @endswitch
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">{{ $title }}</button>
                <a class="btn py-2" href="{{ route('inventory.assets.show', $asset) }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

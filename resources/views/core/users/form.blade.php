@extends('layouts.app')

@section('title', $user->exists ? 'Edit user' : 'Add user')

@section('content')
    <section class="card max-w-xl">
        <form method="POST" action="{{ $user->exists ? route('core.users.update', $user) : route('core.users.store') }}">
            @csrf
            @if ($user->exists) @method('PUT') @endif
            @include('core.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $user->name, 'required' => true, 'attributes' => ['maxlength' => 255]])
            @include('core.partials.input', ['name' => 'email', 'label' => 'Email', 'value' => $user->email, 'type' => 'email', 'required' => true, 'attributes' => ['maxlength' => 255]])
            @include('core.partials.input', ['name' => 'employee_no', 'label' => 'Employee number (optional)', 'value' => $user->employee_no, 'attributes' => ['maxlength' => 30]])
            @include('core.partials.input', ['name' => 'phone', 'label' => 'Phone (optional)', 'value' => $user->phone, 'type' => 'tel', 'attributes' => ['maxlength' => 30]])
            @include('core.partials.select', ['name' => 'office_id', 'label' => 'Office', 'options' => $offices, 'value' => $user->office_id, 'empty' => 'Choose an office', 'required' => true])
            @include('core.partials.select', ['name' => 'department_id', 'label' => 'Department (optional)', 'options' => $departments, 'value' => $user->department_id, 'empty' => 'None'])
            @unless ($user->exists)
                @if ($roles)
                    @include('core.partials.checkboxes', ['name' => 'roles', 'legend' => 'Roles', 'options' => $roles->pluck('name', 'id'), 'checked' => []])
                @endif
                @include('core.partials.new-password')
            @endunless
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Save user</button>
                <a class="btn py-2" href="{{ route('core.users.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

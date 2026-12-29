@extends('layouts.app')

@section('title', 'Approve registration')

@section('content')
    @include('core.partials.status-error')

    <section class="card max-w-xl">
        <h2>{{ $user->name }}</h2>
        <dl class="facts">
            <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>Phone</dt><dd>{{ $user->phone ?? 'Not given' }}</dd></div>
            <div><dt>Registered</dt><dd>{{ App\Support\Settings::dateTime($user->created_at) }}</dd></div>
        </dl>
        <form method="POST" action="{{ route('core.users.approve', $user) }}">
            @csrf
            @include('core.partials.select', ['name' => 'office_id', 'label' => 'Office', 'options' => $offices, 'value' => $user->office_id, 'empty' => 'Choose an office', 'required' => true])
            @include('core.partials.select', ['name' => 'department_id', 'label' => 'Department (optional)', 'options' => $departments, 'value' => $user->department_id, 'empty' => 'None'])
            @include('core.partials.input', ['name' => 'employee_no', 'label' => 'Employee number (optional)', 'value' => $user->employee_no, 'attributes' => ['maxlength' => 30]])
            @include('core.partials.checkboxes', ['name' => 'roles', 'legend' => 'Roles', 'options' => $roles->pluck('name', 'id'), 'checked' => []])
            <div class="mt-6 flex flex-wrap items-center gap-3">
                <button class="btn btn-primary" type="submit">Approve</button>
                @if ($user->registration_status === App\Enums\RegistrationStatus::Pending)
                    <button class="btn py-2" type="submit" formnovalidate formaction="{{ route('core.users.reject', $user) }}">Reject</button>
                @endif
                <a class="btn py-2" href="{{ route('core.users.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

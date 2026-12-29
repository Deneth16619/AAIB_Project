@extends('layouts.app')

@section('title', 'My profile')

@section('content')
    <section class="card max-w-xl">
        <h2>My details</h2>
        <dl class="facts">
            <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
            <div><dt>Employee number</dt><dd>{{ $user->employee_no ?? 'Not set' }}</dd></div>
            <div><dt>Role</dt><dd>{{ $user->roles->pluck('name')->join(', ') ?: 'None' }}</dd></div>
            <div><dt>Office</dt><dd>{{ $user->office?->name ?? 'Not set' }}</dd></div>
            <div><dt>Department</dt><dd>{{ $user->department?->name ?? 'Not set' }}</dd></div>
        </dl>
        <p class="mt-3 text-sm">An administrator changes these for you.</p>
        <form method="POST" action="{{ route('core.profile.update') }}">
            @csrf
            @method('PUT')
            @include('core.partials.input', ['name' => 'name', 'label' => 'Name', 'value' => $user->name, 'required' => true, 'attributes' => ['maxlength' => 255, 'autocomplete' => 'name']])
            @include('core.partials.input', ['name' => 'phone', 'label' => 'Phone (optional)', 'value' => $user->phone, 'type' => 'tel', 'attributes' => ['maxlength' => 30, 'autocomplete' => 'tel']])
            <button class="btn btn-primary mt-6" type="submit">Save details</button>
        </form>
    </section>

    <section class="card max-w-xl">
        <h2>Change password</h2>
        <form method="POST" action="{{ route('core.profile.password') }}">
            @csrf
            @method('PUT')
            @include('core.partials.input', ['name' => 'current_password', 'label' => 'Current password', 'type' => 'password', 'required' => true, 'attributes' => ['autocomplete' => 'current-password']])
            @include('core.partials.new-password')
            <button class="btn btn-primary mt-6" type="submit">Change password</button>
        </form>
    </section>
@endsection

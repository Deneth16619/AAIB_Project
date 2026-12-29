@extends('layouts.guest')

@section('title', 'Create account')

@section('content')
    <h1>Create account</h1>
    <p class="mt-2 text-sm">An administrator must approve your account before you can log in.</p>
    <form method="POST" action="{{ route('register') }}">
        @csrf
        @include('core.partials.input', ['name' => 'name', 'label' => 'Name', 'required' => true, 'attributes' => ['maxlength' => 255, 'autocomplete' => 'name']])
        @include('core.partials.input', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'attributes' => ['maxlength' => 255, 'autocomplete' => 'username']])
        @include('core.partials.input', ['name' => 'phone', 'label' => 'Phone (optional)', 'type' => 'tel', 'attributes' => ['maxlength' => 30, 'autocomplete' => 'tel']])
        @include('core.partials.new-password')
        <button class="btn btn-primary" type="submit">Create account</button>
    </form>
    <p class="mt-4 text-sm"><a class="underline underline-offset-4" href="{{ route('login') }}">Back to log in</a></p>
@endsection

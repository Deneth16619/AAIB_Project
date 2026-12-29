@extends('layouts.app')

@section('title', 'Reset password')

@section('content')
    <section class="card max-w-xl">
        <h2>{{ $user->name }}</h2>
        <p>{{ $user->email }} will be signed out everywhere and must use the new password.</p>
        <form method="POST" action="{{ route('core.users.password', $user) }}">
            @csrf
            @method('PUT')
            @include('core.partials.new-password')
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Reset password</button>
                <a class="btn py-2" href="{{ route('core.users.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    <h1>Log in</h1>
    @if (session('status'))
        <p class="notice mt-3" role="status">{{ session('status') }}</p>
    @endif
    <form method="POST" action="{{ route('login') }}">
        @csrf
        @error('email')
            <p class="form-error" id="login-error" role="alert">{{ $message }}</p>
        @enderror
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus @error('email') aria-describedby="login-error" @enderror>
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button class="btn btn-primary" type="submit">Log in</button>
    </form>
    @if (App\Support\Settings::get('registration_open'))
        <p class="mt-4 text-sm">No account yet? <a class="underline underline-offset-4" href="{{ route('register') }}">Create an account</a></p>
    @endif
@endsection

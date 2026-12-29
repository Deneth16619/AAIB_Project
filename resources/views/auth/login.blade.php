@extends('layouts.guest')

@section('title', 'Log in')

@section('content')
    <h1>Log in</h1>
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
@endsection

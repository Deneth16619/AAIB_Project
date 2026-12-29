@extends('layouts.guest')

@section('title', 'No access')

@section('content')
    <h1>No access</h1>
    <p>Your role does not allow you to open this page. Ask an administrator if you need it.</p>
    <a class="btn btn-primary" href="{{ route('dashboard') }}">Go to dashboard</a>
@endsection

@extends('layouts.app')

{{-- Base of every ticketing page: navigation bar, form errors, then the page itself in @section('desk'). --}}
@section('content')
    @vite(['resources/css/ticketing.css', 'resources/js/ticketing.js'])
    @php($unread = auth()->user()->unreadNotifications()->where('type', App\Notifications\Ticketing\DeskNotification::class)->count())
    <div class="desk">
        <div class="desk-bar">
            @yield('actions')
            @can('tickets.view')
                <a class="btn push" href="{{ route('ticketing.notifications.index') }}">
                    <i data-lucide="bell"></i> Notifications
                    @if ($unread) <span class="count">{{ $unread }}<span class="sr-only"> unread</span></span> @endif
                </a>
            @endcan
            @can('tickets.create')
                @unless (request()->routeIs('ticketing.tickets.create'))
                    <a class="btn btn-primary" href="{{ route('ticketing.tickets.create') }}"><i data-lucide="plus"></i> Create ticket</a>
                @endunless
            @endcan
        </div>
        @if ($errors->any())
            <div class="form-error" role="alert">
                @foreach (array_unique($errors->all()) as $message)
                    <div>{{ $message }}</div>
                @endforeach
            </div>
        @endif
        @yield('desk')
    </div>
@endsection

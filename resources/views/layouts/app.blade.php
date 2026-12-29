<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div class="shell">
        <aside class="sidebar" id="sidebar">
            <a class="brand" href="{{ route('dashboard') }}">{{ App\Support\Settings::get('organization_name') }} <span>Inventory &amp; Ticketing</span></a>
            <nav aria-label="Main menu">
                <a class="nav-link" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
                @foreach ($menu as $section)
                    <p class="nav-title">{{ $section['title'] }}</p>
                    @foreach ($section['items'] as $item)
                        <a class="nav-link" href="{{ route($item['route']) }}" @if (request()->routeIs(Str::beforeLast($item['route'], '.').'.*')) aria-current="page" @endif>{{ $item['label'] }}</a>
                    @endforeach
                @endforeach
            </nav>
        </aside>
        <div class="page">
            <header class="topbar">
                <button class="btn md:hidden" type="button" aria-controls="sidebar" aria-expanded="false" data-menu-button>Menu</button>
                <h1>@yield('title')</h1>
                <div class="account">
                    @can('profile.edit')
                        <a class="underline underline-offset-4" href="{{ route('core.profile.edit') }}">{{ auth()->user()->name }}</a>
                    @else
                        <span>{{ auth()->user()->name }}</span>
                    @endcan
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn" type="submit">Log out</button>
                    </form>
                </div>
            </header>
            <main class="content">
                @if (session('status'))
                    <p class="notice" role="status">{{ session('status') }}</p>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
</body>
</html>

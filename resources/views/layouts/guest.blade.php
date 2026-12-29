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
    <main class="guest">
        <div class="guest-box">
            <p class="brand">AAIB <span>Inventory &amp; Ticketing</span></p>
            @yield('content')
        </div>
    </main>
</body>
</html>

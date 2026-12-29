@php $settings = App\Support\Settings::all(); @endphp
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
            <p class="brand">{{ $settings['organization_name'] }} <span>Inventory &amp; Ticketing</span></p>
            @yield('content')
            @if ($settings['contact_email'] || $settings['contact_phone'] || $settings['contact_address'])
                <address class="mt-6 border-t border-[#d8e0dd] pt-4 text-sm not-italic">
                    Need help? {{ collect([$settings['contact_email'], $settings['contact_phone']])->filter()->join(', ') }}
                    <span class="block whitespace-pre-line">{{ $settings['contact_address'] }}</span>
                </address>
            @endif
        </div>
    </main>
</body>
</html>

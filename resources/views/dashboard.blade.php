@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <section class="card">
        <h2>Welcome, {{ $user->name }}</h2>
        <dl class="facts">
            <div><dt>Role</dt><dd>{{ $user->roles->pluck('name')->join(', ') ?: 'None' }}</dd></div>
            <div><dt>Office</dt><dd>{{ $user->office?->name ?? 'Not set' }}</dd></div>
            <div><dt>Department</dt><dd>{{ $user->department?->name ?? 'Not set' }}</dd></div>
        </dl>
    </section>

    @include('core.partials.dashboard')

    <div class="grid">
        @foreach ($menu as $section)
            <section class="card">
                <h2>{{ $section['title'] }}</h2>
                <ul class="links">
                    @foreach ($section['items'] as $item)
                        <li><a href="{{ route($item['route']) }}">{{ $item['label'] }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>

    <section class="card">
        <h2>Your recent login attempts</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>Result</th><th>IP address</th></tr></thead>
                <tbody>
                    @forelse ($recentLogins as $login)
                        <tr>
                            <td>{{ App\Support\Settings::dateTime($login->attempted_at) }}</td>
                            <td>{{ $login->status->name }}</td>
                            <td>{{ $login->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No login attempts yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

{{-- core: from App\Support\CoreDashboard, with only what this user may see --}}
@php use App\Support\Settings; @endphp

@if ($core['totals'])
    <div class="grid">
        @foreach ($core['totals'] as $total)
            <a class="card hover:border-[#0f6b57]!" href="{{ $total['url'] }}">
                {{ $total['label'] }}
                <strong class="block text-3xl font-semibold">{{ $total['count'] }}</strong>
            </a>
        @endforeach
    </div>
@endif

@if ($core['activity'] !== null)
    <div class="grid">
        <section class="card">
            <h2>Recent activity</h2>
            <ul>
                @forelse ($core['activity'] as $log)
                    <li class="py-1">{{ $log->action }}<div class="text-sm">{{ $log->user?->name ?? 'System or guest' }}, {{ Settings::dateTime($log->created_at) }}</div></li>
                @empty
                    <li>No activity yet.</li>
                @endforelse
            </ul>
            <p class="links mt-2"><a href="{{ route('core.audit-logs.index') }}">All audit logs</a></p>
        </section>
        <section class="card">
            <h2>Failed logins, last 7 days</h2>
            <ul>
                @forelse ($core['failedLogins'] as $login)
                    <li class="py-1 wrap-anywhere">{{ $login->email }}<div class="text-sm">{{ $login->status->name }}, {{ Settings::dateTime($login->attempted_at) }}</div></li>
                @empty
                    <li>No failed logins.</li>
                @endforelse
            </ul>
            <p class="links mt-2"><a href="{{ route('core.login-history.index') }}">Login history</a></p>
        </section>
    </div>
@endif

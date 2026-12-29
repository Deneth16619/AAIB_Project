@extends('layouts.app')

@section('title', 'Login history')

@php use App\Support\Settings; @endphp

@section('content')
    <section class="card">
        <form class="mb-4 flex flex-wrap items-end gap-3" method="GET">
            @include('core.partials.input', ['name' => 'q', 'label' => 'User or email', 'value' => $filters['q'], 'type' => 'search'])
            @include('core.partials.select', ['name' => 'result', 'label' => 'Result', 'options' => $results, 'value' => $filters['result'], 'empty' => 'All'])
            @include('core.partials.input', ['name' => 'from', 'label' => 'From', 'value' => $filters['from'], 'type' => 'date'])
            @include('core.partials.input', ['name' => 'to', 'label' => 'To', 'value' => $filters['to'], 'type' => 'date'])
            <button class="btn py-2" type="submit">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>User</th><th>Email typed</th><th>Result</th><th>Logged out</th><th>IP address</th></tr></thead>
                <tbody>
                    @forelse ($logins as $login)
                        <tr>
                            <td class="whitespace-nowrap">{{ Settings::dateTime($login->attempted_at) }}</td>
                            <td>{{ $login->user?->name ?? 'Unknown' }}</td>
                            <td>{{ $login->email }}</td>
                            <td>{{ $login->status->name }}</td>
                            <td class="whitespace-nowrap">{{ Settings::dateTime($login->logged_out_at) }}</td>
                            <td>{{ $login->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No logins found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logins->links() }}</div>
    </section>
@endsection

@extends('layouts.app')

@section('title', 'Audit logs')

@section('content')
    <section class="card">
        <form class="mb-4 flex flex-wrap items-end gap-3" method="GET">
            @include('core.partials.select', ['name' => 'user', 'label' => 'User', 'options' => $users, 'value' => $filters['user'], 'empty' => 'All users'])
            @include('core.partials.select', ['name' => 'action', 'label' => 'Action', 'options' => $actions, 'value' => $filters['action'], 'empty' => 'All actions'])
            @include('core.partials.input', ['name' => 'from', 'label' => 'From', 'value' => $filters['from'], 'type' => 'date'])
            @include('core.partials.input', ['name' => 'to', 'label' => 'To', 'value' => $filters['to'], 'type' => 'date'])
            <button class="btn py-2" type="submit">Search</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Record</th><th>Changes</th><th>IP address</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr class="align-top">
                            <td class="whitespace-nowrap">{{ App\Support\Settings::dateTime($log->created_at) }}</td>
                            <td>{{ $log->user?->name ?? 'System or guest' }}</td>
                            <td>{{ $log->action }}</td>
                            <td>{{ $log->auditable_type ? Str::headline(class_basename($log->auditable_type)).' #'.$log->auditable_id : '' }}</td>
                            <td>
                                @if ($log->changes_list)
                                    <details>
                                        <summary class="cursor-pointer">{{ count($log->changes_list) }} {{ Str::plural('field', count($log->changes_list)) }}</summary>
                                        <ul class="mt-1 text-sm wrap-anywhere">
                                            @foreach ($log->changes_list as $field => [$old, $new])
                                                <li><b>{{ $field }}</b>: {{ $old !== '' ? "$old → " : '' }}{{ $new !== '' ? $new : 'empty' }}</li>
                                            @endforeach
                                        </ul>
                                    </details>
                                @endif
                            </td>
                            <td>{{ $log->ip_address }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No logs found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $logs->links() }}</div>
    </section>
@endsection

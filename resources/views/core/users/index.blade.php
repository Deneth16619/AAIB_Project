@extends('layouts.app')

@section('title', 'Users')

@php use App\Enums\RegistrationStatus; @endphp

@section('content')
    @include('core.partials.status-error')

    @can('registrations.approve')
        @if ($pendingCount && $filters['status'] !== 'pending')
            <div class="flex flex-wrap items-center justify-between gap-3 rounded border border-amber-500 bg-amber-50 p-3">
                <span>{{ $pendingCount }} {{ Str::plural('registration', $pendingCount) }} waiting for approval.</span>
                <a class="btn" href="{{ route('core.users.index', ['status' => 'pending']) }}">Show registrations</a>
            </div>
        @endif
    @endcan

    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('core.partials.input', ['name' => 'q', 'label' => 'Name, email or employee number', 'value' => $filters['q'], 'type' => 'search'])
                @include('core.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices, 'value' => $filters['office'], 'empty' => 'All offices'])
                @include('core.partials.select', ['name' => 'department', 'label' => 'Department', 'options' => $departments, 'value' => $filters['department'], 'empty' => 'All departments'])
                @include('core.partials.select', ['name' => 'role', 'label' => 'Role', 'options' => $roles, 'value' => $filters['role'], 'empty' => 'All roles'])
                @include('core.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => ['active' => 'Active', 'inactive' => 'Inactive', 'pending' => 'Waiting for approval'], 'value' => $filters['status'], 'empty' => 'All'])
                <button class="btn py-2" type="submit">Search</button>
            </form>
            @can('users.manage')
                <a class="btn btn-primary" href="{{ route('core.users.create') }}">Add user</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Office</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                    @forelse ($users as $user)
                        @php
                            $isSelf = $user->is(auth()->user());
                            $undecided = in_array($user->registration_status, [RegistrationStatus::Pending, RegistrationStatus::Rejected], true);
                        @endphp
                        <tr>
                            <td>{{ $user->name }}{{ $user->employee_no ? " ({$user->employee_no})" : '' }}<div class="text-sm">{{ $user->email }}</div></td>
                            <td>{{ $user->office?->name }}<div class="text-sm">{{ $user->department?->name }}</div></td>
                            <td>{{ $user->roles->pluck('name')->join(', ') ?: 'None' }}</td>
                            <td>
                                {{ match (true) {
                                    $user->registration_status === RegistrationStatus::Pending => 'Waiting for approval',
                                    $user->registration_status === RegistrationStatus::Rejected => 'Registration rejected',
                                    default => $user->is_active ? 'Active' : 'Inactive',
                                } }}
                            </td>
                            <td>
                                <div class="flex flex-wrap gap-2">
                                    @if ($undecided)
                                        @can('registrations.approve')<a class="btn" href="{{ route('core.users.approve', $user) }}" aria-label="Decide on {{ $user->name }}">Approve or reject</a>@endcan
                                    @elseif ($mayManage($user))
                                        @can('users.manage')<a class="btn" href="{{ route('core.users.edit', $user) }}" aria-label="Edit {{ $user->name }}">Edit</a>@endcan
                                        @unless ($isSelf)
                                            @can('roles.manage')<a class="btn" href="{{ route('core.users.roles', $user) }}" aria-label="Roles of {{ $user->name }}">Roles</a>@endcan
                                            @can('users.manage')
                                                <a class="btn" href="{{ route('core.users.password', $user) }}" aria-label="Reset password of {{ $user->name }}">Reset password</a>
                                                @include('core.partials.status-button', ['action' => route('core.users.status', $user), 'active' => $user->is_active, 'name' => $user->name])
                                            @endcan
                                        @endunless
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No users found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $users->links() }}</div>
    </section>
@endsection

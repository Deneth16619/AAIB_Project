@extends('layouts.app')

@section('title', 'Roles')

@section('content')
    <section class="card">
        <p class="mb-4">Permissions belong to roles. To give a role to someone, open <a class="underline underline-offset-4" href="{{ route('core.users.index') }}">Users</a> and choose Roles next to their name.</p>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Role</th><th>Users</th><th>Permissions</th><th>Actions</th></tr></thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td>{{ $role->name }}</td>
                            <td>{{ $role->users_count }}</td>
                            <td>{{ $role->permissions_count }}</td>
                            <td>
                                @if ($role->lock_reason)
                                    {{ $role->lock_reason }}
                                @else
                                    <a class="btn" href="{{ route('core.roles.edit', $role) }}" aria-label="Permissions of {{ $role->name }}">Change permissions</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection

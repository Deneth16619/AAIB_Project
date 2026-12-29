@extends('layouts.app')

@section('title', 'Departments')

@section('content')
    @include('core.partials.status-error')

    <section class="card">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <form class="flex flex-wrap items-end gap-3" method="GET">
                @include('core.partials.input', ['name' => 'q', 'label' => 'Name or code', 'value' => $filters['q'], 'type' => 'search'])
                @include('core.partials.select', ['name' => 'office', 'label' => 'Office', 'options' => $offices, 'value' => $filters['office'], 'empty' => 'All offices'])
                @include('core.partials.select', ['name' => 'status', 'label' => 'Status', 'options' => ['active' => 'Active', 'inactive' => 'Inactive'], 'value' => $filters['status'], 'empty' => 'All'])
                <button class="btn py-2" type="submit">Search</button>
            </form>
            @can('departments.manage')
                <a class="btn btn-primary" href="{{ route('core.departments.create') }}">Add department</a>
            @endcan
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Code</th><th>Department</th><th>Office</th><th>Users</th><th>Status</th>@can('departments.manage')<th>Actions</th>@endcan</tr></thead>
                <tbody>
                    @forelse ($departments as $department)
                        <tr>
                            <td>{{ $department->code }}</td>
                            <td>{{ $department->name }}</td>
                            <td>{{ $department->office->name }}</td>
                            <td>{{ $department->users_count }}</td>
                            <td>{{ $department->is_active ? 'Active' : 'Inactive' }}</td>
                            @can('departments.manage')
                                <td>
                                    <div class="flex gap-2">
                                        <a class="btn" href="{{ route('core.departments.edit', $department) }}" aria-label="Edit {{ $department->name }}">Edit</a>
                                        @include('core.partials.status-button', ['action' => route('core.departments.status', $department), 'active' => $department->is_active, 'name' => $department->name])
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td colspan="6">No departments found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $departments->links() }}</div>
    </section>
@endsection

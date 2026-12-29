@extends('layouts.app')

@section('title', 'User roles')

@section('content')
    @include('core.partials.status-error')

    <section class="card max-w-xl">
        <h2>{{ $user->name }}</h2>
        <form method="POST" action="{{ route('core.users.roles', $user) }}">
            @csrf
            @method('PUT')
            @include('core.partials.checkboxes', ['name' => 'roles', 'legend' => 'Roles', 'options' => $roles->pluck('name', 'id'), 'checked' => $user->roles->modelKeys()])
            <div class="mt-6 flex items-center gap-3">
                <button class="btn btn-primary" type="submit">Save roles</button>
                <a class="btn py-2" href="{{ route('core.users.index') }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection

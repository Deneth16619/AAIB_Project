@extends('layouts.app')

@section('title', "Permissions: {$role->name}")

@section('content')
    @include('core.partials.errors')

    <form method="POST" action="{{ route('core.roles.update', $role) }}">
        @csrf
        @method('PUT')
        <div class="grid">
            @foreach ($modules as $module => $permissions)
                <fieldset class="card">
                    <legend class="float-left mb-2 w-full text-lg font-semibold">{{ ucfirst($module) }}</legend>
                    <div class="clear-both">
                        @foreach ($permissions as $permission)
                            @php $has = $role->permissions->contains($permission); @endphp
                            <label class="mt-1 mb-0 flex items-start gap-2 font-normal">
                                @if ($own->contains($permission->name))
                                    <input class="mt-1.5 w-auto" type="checkbox" name="permissions[]" value="{{ $permission->id }}" @checked($has)>
                                @else
                                    <input class="mt-1.5 w-auto" type="checkbox" disabled @checked($has)>
                                    @if ($has)<input type="hidden" name="permissions[]" value="{{ $permission->id }}">@endif
                                @endif
                                {{ $permission->label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        <div class="mt-6 flex items-center gap-3">
            <button class="btn btn-primary" type="submit">Save permissions</button>
            <a class="btn py-2" href="{{ route('core.roles.index') }}">Cancel</a>
        </div>
    </form>
@endsection

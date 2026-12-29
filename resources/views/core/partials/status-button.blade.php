{{-- action (URL), active (bool), name (what is being changed) --}}
<form method="POST" action="{{ $action }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="is_active" value="{{ $active ? 0 : 1 }}">
    <button class="btn" type="submit" aria-label="{{ $active ? 'Deactivate' : 'Activate' }} {{ $name }}">{{ $active ? 'Deactivate' : 'Activate' }}</button>
</form>

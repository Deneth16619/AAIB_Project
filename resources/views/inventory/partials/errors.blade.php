@if ($errors->any())
    <div class="form-error mt-0!" role="alert">
        @foreach (array_unique($errors->all()) as $message)
            <div>{{ $message }}</div>
        @endforeach
    </div>
@endif

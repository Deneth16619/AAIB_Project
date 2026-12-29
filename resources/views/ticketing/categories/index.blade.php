@extends('ticketing.layout')

@section('title', 'Ticket categories')

@section('desk')
    <section class="card">
        <h2>Categories</h2>
        @foreach ($categories as $category)
            <details class="action">
                <summary><i data-lucide="{{ $category->icon }}"></i> {{ $category->name }}
                    <span class="muted small">{{ $category->tickets_count }} {{ Str::plural('ticket', $category->tickets_count) }}@unless ($category->is_active), switched off @endunless</span></summary>
                <form method="POST" action="{{ route('ticketing.categories.update', $category) }}">
                    @csrf @method('PUT')
                    @include('ticketing.categories.fields', ['key' => $category->id])
                </form>
            </details>
        @endforeach
    </section>
    <form class="card" method="POST" action="{{ route('ticketing.categories.store') }}">
        @csrf
        <h2>New category</h2>
        @include('ticketing.categories.fields', ['key' => 'new', 'category' => new App\Models\Ticketing\TicketCategory(['is_active' => true, 'sort_order' => 100])])
    </form>
@endsection

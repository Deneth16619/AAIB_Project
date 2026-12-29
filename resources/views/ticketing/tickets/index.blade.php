@extends('ticketing.layout')

@section('title', $title)

@section('desk')
    <form class="card filters" method="GET">
        <div><label for="q">Number or subject</label><input id="q" name="q" type="search" value="{{ $filters['q'] ?? '' }}"></div>
        @php
            $selects = [
                'status' => ['Status', ['open' => 'All open', 'overdue' => 'Overdue'] + collect(App\Enums\Ticketing\TicketStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()],
                'priority' => ['Priority', collect(App\Enums\Ticketing\TicketPriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()])],
                'category_id' => ['Category', $categories],
            ] + ($offices->isNotEmpty() ? ['office_id' => ['Office', $offices]] : []);
        @endphp
        @foreach ($selects as $name => [$label, $options])
            <div>
                <label for="{{ $name }}">{{ $label }}</label>
                <select id="{{ $name }}" name="{{ $name }}">
                    <option value="">Any</option>
                    @foreach ($options as $key => $text)
                        <option value="{{ $key }}" @selected((string) ($filters[$name] ?? '') === (string) $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        <div class="actions" style="flex: 0 0 auto">
            <button class="btn"><i data-lucide="search"></i> Search</button>
            @if (array_filter($filters)) <a class="text-link small" href="{{ url()->current() }}">Clear</a> @endif
        </div>
    </form>

    <section class="card">
        <x-ticketing.ticket-table :tickets="$tickets" :empty="array_filter($filters) ? 'No tickets match this search.' : 'No tickets yet.'" />
        <div class="mt-4">{{ $tickets->links() }}</div>
    </section>
@endsection

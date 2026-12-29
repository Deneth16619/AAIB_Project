@extends('layouts.app')

@section('title', 'QR codes')

@section('content')
    @include('inventory.partials.errors')

    @if ($localOnly)
        <div class="rounded border border-amber-500 bg-amber-50 p-3">
            These codes open {{ config('app.url') }}, which works only on this computer. Before you print labels for real use, set APP_URL in .env to an address phones can open.
        </div>
    @endif

    <section class="card">
        <form class="mb-4 flex flex-wrap items-end gap-3" method="GET">
            @include('inventory.partials.select', ['name' => 'type', 'label' => 'Show', 'options' => ['items' => 'Items', 'assets' => 'Assets'], 'value' => $type])
            @include('inventory.partials.input', ['name' => 'q', 'label' => 'Name or code', 'value' => $search, 'type' => 'search'])
            <button class="btn py-2" type="submit">Show</button>
        </form>

        <form method="GET" action="{{ route('inventory.qr-codes.labels') }}" target="_blank">
            <input type="hidden" name="type" value="{{ $type }}">
            @if (auth()->user()->can('qr_codes.manage') && $records->isNotEmpty())
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    <button class="btn btn-primary" type="submit">Print selected labels</button>
                    <button class="btn py-2" type="button" data-select-all>Select all on this page</button>
                </div>
            @endif
            <div class="grid grid-cols-[repeat(auto-fill,minmax(11rem,1fr))]">
                @forelse ($records as $record)
                    <div class="rounded border border-[#d8e0dd] p-3 text-center">
                        <div class="mx-auto w-32 [&>svg]:h-auto [&>svg]:w-full" role="img" aria-label="QR code for {{ $record->code }}">{!! $codes[$record->id] !!}</div>
                        <a class="font-medium underline underline-offset-4" href="{{ route($type === 'assets' ? 'inventory.assets.show' : 'inventory.items.show', $record) }}">{{ $record->code }}</a>
                        <div class="text-sm">{{ $record->name }}</div>
                        @can('qr_codes.manage')
                            <label class="mt-2 mb-0 inline-flex items-center gap-2 text-sm">
                                <input class="w-auto" type="checkbox" name="ids[]" value="{{ $record->id }}"> Print {{ $record->code }}
                            </label>
                        @endcan
                    </div>
                @empty
                    <p>Nothing found.</p>
                @endforelse
            </div>
        </form>
        <div class="mt-4">{{ $records->links() }}</div>
    </section>
    <script>
        document.querySelector('[data-select-all]')?.addEventListener('click', () => {
            document.querySelectorAll('input[name="ids[]"]').forEach((box) => { box.checked = true; });
        });
    </script>
@endsection

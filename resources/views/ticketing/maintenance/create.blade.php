@extends('ticketing.layout')

@section('title', 'New maintenance request')

@section('desk')
    <form class="card" method="POST" action="{{ route('ticketing.maintenance.store') }}">
        @csrf
        @if ($ticket)
            <p class="mb-4">For ticket <a class="text-link" href="{{ route('ticketing.tickets.show', $ticket) }}">{{ $ticket->ticket_no }}: {{ $ticket->subject }}</a></p>
            <input type="hidden" name="ticket_id" value="{{ $ticket->id }}">
        @endif
        <x-ticketing.field name="title" label="Work to be done" maxlength="150" :value="$ticket?->subject" required />
        <x-ticketing.field name="description" label="Details" type="textarea" maxlength="5000" />
        @if ($asset)
            <p class="mb-4">Asset: {{ $asset->label() }}</p>
        @else
            <x-ticketing.picker name="asset_id" label="Asset (optional)" :url="route('ticketing.lookup.assets')" :connected="$assetsConnected" hint="Search by asset tag, name or serial number" missing="The asset register is not connected yet" />
        @endif
        <div class="fields">
            <x-ticketing.field name="technician_id" label="Technician" empty="Decide later" :options="$technicians->mapWithKeys(fn ($t) => [$t->id => $t->name.($t->department ? ', '.$t->department->name : '')])" />
            <x-ticketing.field name="scheduled_date" label="Planned date (optional)" type="date" />
            @if ($offices->isNotEmpty() && ! $ticket)
                <x-ticketing.field name="office_id" label="Office" empty="Same as the asset, or my office" :options="$offices" />
            @endif
        </div>
        <button class="btn btn-primary">Create request</button>
    </form>
@endsection

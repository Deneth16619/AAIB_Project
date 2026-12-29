@extends('ticketing.layout')

@section('title', $schedule->exists ? 'Edit schedule' : 'New schedule')

@section('desk')
    <form class="card" method="POST" action="{{ $schedule->exists ? route('ticketing.schedules.update', $schedule) : route('ticketing.schedules.store') }}">
        @csrf
        @if ($schedule->exists) @method('PUT') @endif
        <x-ticketing.field name="title" label="Work to be done" :value="$schedule->title" maxlength="150" required />
        <x-ticketing.field name="instructions" label="Instructions" type="textarea" :value="$schedule->instructions" maxlength="5000" />
        <div class="fields">
            <x-ticketing.field name="frequency" label="Repeats" :value="$schedule->frequency->value" :options="['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly']" />
            <x-ticketing.field name="interval_count" label="Every" type="number" min="1" max="365" :value="$schedule->interval_count" required hint="2 with Weekly means every 2 weeks" />
            <x-ticketing.field name="start_date" label="First date" type="date" :value="$schedule->start_date->toDateString()" required />
            <x-ticketing.field name="lead_days" label="Alert this many days before" type="number" min="0" max="90" :value="$schedule->lead_days" required />
        </div>
        <x-ticketing.picker name="asset_id" label="Asset (optional)" :url="route('ticketing.lookup.assets')" :connected="$assetsConnected" :value="$schedule->asset_id" :text="$asset?->label()" missing="The asset register is not connected yet" />
        <div class="fields">
            <x-ticketing.field name="technician_id" label="Technician" empty="Decide later" :value="$schedule->technician_id" :options="$technicians->mapWithKeys(fn ($t) => [$t->id => $t->name.($t->department ? ', '.$t->department->name : '')])" />
            @if ($offices->isNotEmpty())
                <x-ticketing.field name="office_id" label="Office" empty="Same as the asset, or my office" :value="$schedule->office_id" :options="$offices" />
            @endif
        </div>
        <button class="btn btn-primary">Save schedule</button>
    </form>
@endsection

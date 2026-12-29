@extends('ticketing.layout')

@section('title', 'Create ticket')

@section('desk')
    <div class="cols">
        <form class="card" method="POST" action="{{ route('ticketing.tickets.store') }}" enctype="multipart/form-data">
            @csrf
            <x-ticketing.field name="subject" label="What is the problem?" maxlength="150" required placeholder="Printer on floor 2 jams" />
            <div class="fields">
                <x-ticketing.field name="category_id" label="Category" :options="$categories->pluck('name', 'id')" empty="Choose" required />
                <x-ticketing.field name="priority" label="Priority" value="medium" required :options="['low' => 'Low: can wait', 'medium' => 'Medium: slows my work', 'high' => 'High: I cannot work', 'critical' => 'Critical: a whole office is stopped']" />
            </div>
            <x-ticketing.field name="description" label="Details" type="textarea" rows="6" maxlength="5000" required hint="When did it start? What did you see? Where is it?" />
            <x-ticketing.picker name="asset_id" label="Asset (optional)" :url="route('ticketing.lookup.assets')" :connected="$assetsConnected"
                hint="Search by asset tag, name or serial number" missing="The asset register is not connected yet" />
            @can('ticket_attachments.create') <x-ticketing.uploads /> @endcan
            <div class="actions"><button class="btn btn-primary"><i data-lucide="send"></i> Submit ticket</button></div>
        </form>
        <aside class="card">
            <h2>Sent with your ticket</h2>
            <dl class="facts-list">
                <div><dt>Requester</dt><dd>{{ auth()->user()->name }}</dd></div>
                <div><dt>Office</dt><dd>{{ auth()->user()->office?->name ?? 'Not set' }}</dd></div>
                <div><dt>Department</dt><dd>{{ auth()->user()->department?->name ?? 'Not set' }}</dd></div>
            </dl>
        </aside>
    </div>
@endsection

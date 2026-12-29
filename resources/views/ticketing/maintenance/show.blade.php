@extends('ticketing.layout')

@section('title', $record->record_no)

@section('desk')
    @php($working = $record->status === App\Enums\Ticketing\MaintenanceStatus::InProgress)
    <div class="cols">
        <div class="stack">
            <section class="card">
                <div class="mb-2"><x-ticketing.status :status="$record->status" /></div>
                <h2>{{ $record->title }}</h2>
                @if ($record->description) <p class="prose">{{ $record->description }}</p> @endif
                @if ($record->outcome) <h3 class="mt-4">{{ $record->status->value === 'cancelled' ? 'Reason for cancelling' : 'Outcome' }}</h3><p class="prose">{{ $record->outcome }}</p> @endif
            </section>

            @can('work', $record)
                @if ($working)
                    <form class="card" method="POST" action="{{ route('ticketing.maintenance.entries', $record) }}">
                        @csrf
                        <h2>Record work</h2>
                        <x-ticketing.field name="entry_type" label="Entry" :options="['inspection' => 'Inspection', 'repair' => 'Repair', 'cost' => 'Cost']" data-entry-type />
                        <x-ticketing.field name="body" label="Details" type="textarea" rows="3" maxlength="5000" required />
                        <div class="fields" data-cost>
                            <x-ticketing.field name="cost_type" label="Cost type" :options="['labour' => 'Labour', 'other' => 'Other']" />
                            <x-ticketing.field name="amount" label="Amount (LKR)" type="number" min="0.01" step="0.01" required />
                        </div>
                        <button class="btn btn-primary">Add entry</button>
                    </form>
                @endif
            @endcan

            <section class="card">
                <h2>Spare parts</h2>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Part</th><th class="num">Quantity</th><th class="num">Unit cost</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @forelse ($record->parts as $part)
                                <tr>
                                    <td>{{ $part->item_name }}
                                        <div class="muted small">{{ $part->requester->name }}{{ $part->note ? ": {$part->note}" : '' }}</div>
                                        @if ($part->decision_note) <div class="muted small">Decision: {{ $part->decision_note }}</div> @endif
                                        @if ($part->stock_reference) <div class="muted small">Stock reference {{ $part->stock_reference }}{{ $part->return_reference ? ", returned as {$part->return_reference}" : '' }}</div> @endif
                                    </td>
                                    <td class="num">{{ $part->quantity }}</td>
                                    <td class="num">{{ number_format((float) $part->unit_cost, 2) }}</td>
                                    <td><x-ticketing.status :status="$part->status" /></td>
                                    <td>
                                        <div class="actions">
                                            @can('approveParts', $record)
                                                @if ($part->status->value === 'requested')
                                                    @if ($part->requested_by !== auth()->id())
                                                        <form method="POST" action="{{ route('ticketing.parts.update', [$part, 'approve']) }}">@csrf<button class="btn">Approve</button></form>
                                                    @endif
                                                    <details>
                                                        <summary class="btn btn-danger">Reject</summary>
                                                        <form method="POST" action="{{ route('ticketing.parts.update', [$part, 'reject']) }}" class="mt-2">@csrf
                                                            <label for="reject-{{ $part->id }}">Reason</label><input id="reject-{{ $part->id }}" name="note" maxlength="255" required><button class="btn mt-2">Reject part</button></form>
                                                    </details>
                                                @endif
                                            @endcan
                                            @can('work', $record)
                                                @if ($part->status->value === 'approved')
                                                    @if ($canIssue)
                                                        <form method="POST" action="{{ route('ticketing.parts.update', [$part, 'issue']) }}">@csrf<button class="btn">Issue</button></form>
                                                    @else
                                                        <span class="muted small">Waiting for the inventory stock service</span>
                                                    @endif
                                                @endif
                                                @if ($part->status->value === 'issued')
                                                    <form method="POST" action="{{ route('ticketing.parts.update', [$part, 'return']) }}" data-confirm="Return this part to stock?">@csrf<button class="btn">Return</button></form>
                                                @endif
                                                @if (in_array($part->status->value, ['requested', 'approved']))
                                                    <form method="POST" action="{{ route('ticketing.parts.update', [$part, 'cancel']) }}">@csrf<button class="btn">Cancel</button></form>
                                                @endif
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="empty" colspan="5">No parts requested.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($working)
                    @can('work', $record)
                        <details class="action" @if ($errors->hasAny(['item_id', 'quantity'])) open @endif>
                            <summary>Request a part</summary>
                            <form method="POST" action="{{ route('ticketing.parts.store', $record) }}">
                                @csrf
                                <x-ticketing.picker name="item_id" label="Item" :url="route('ticketing.lookup.items')" required hint="Search by item code or name" />
                                <div class="fields">
                                    <x-ticketing.field name="quantity" label="Quantity" type="number" min="1" max="10000" value="1" required />
                                    <x-ticketing.field name="note" id="part-note" label="Note (optional)" maxlength="255" />
                                </div>
                                <button class="btn">Request part</button>
                            </form>
                        </details>
                    @endcan
                @endif
            </section>

            <section class="card">
                <h2>Work history</h2>
                <ol class="timeline">
                    @foreach ($logs as $log)
                        <li @class(['is-comment' => $log->entry_type !== 'status'])>
                            <span class="dot"><i data-lucide="{{ ['inspection' => 'search', 'repair' => 'wrench', 'cost' => 'file-text'][$log->entry_type] ?? 'history' }}"></i></span>
                            <div><strong>{{ $log->user?->name ?? 'System' }}</strong> {{ $log->entry_type === 'status' ? '' : $log->entry_type }}
                                @if ($log->cost_type) ({{ $log->cost_type }}, LKR {{ number_format((float) $log->amount, 2) }}) @endif
                                <time class="muted small" datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->format('j M Y, H:i') }}</time></div>
                            <div class="prose">{{ $log->body }}</div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <aside class="stack">
            @can('work', $record)
                <section class="card">
                    <h2>Actions</h2>
                    @if ($record->status->value === 'assigned')
                        <form method="POST" action="{{ route('ticketing.maintenance.start', $record) }}" class="mb-3">@csrf<button class="btn btn-primary"><i data-lucide="play"></i> Start work</button></form>
                    @endif
                    @if ($working)
                        <details class="action" @if ($errors->hasAny(['outcome', 'condition_after'])) open @endif>
                            <summary>Complete</summary>
                            <form method="POST" action="{{ route('ticketing.maintenance.complete', $record) }}">
                                @csrf
                                <x-ticketing.field name="outcome" label="Outcome" type="textarea" rows="3" maxlength="5000" required />
                                @if ($record->asset_id)
                                    @php($conditions = config('ticketing.asset_conditions'))
                                    <x-ticketing.field name="condition_after" label="Asset condition now" empty="Choose" :options="array_combine($conditions, $conditions)" required />
                                @endif
                                <button class="btn">Complete work</button>
                            </form>
                        </details>
                    @endif
                    @can('assign', $record)
                        <details class="action" @if (! $record->technician_id) open @endif>
                            <summary>{{ $record->technician_id ? 'Change technician' : 'Assign technician' }}</summary>
                            <form method="POST" action="{{ route('ticketing.maintenance.assign', $record) }}">
                                @csrf
                                <x-ticketing.field name="technician_id" label="Technician" empty="Choose" :value="$record->technician_id" :options="$technicians->mapWithKeys(fn ($t) => [$t->id => $t->name.($t->department ? ', '.$t->department->name : '')])" required />
                                <button class="btn">Save</button>
                            </form>
                        </details>
                    @endcan
                    <details class="action">
                        <summary>Cancel work</summary>
                        <form method="POST" action="{{ route('ticketing.maintenance.cancel', $record) }}">
                            @csrf
                            <x-ticketing.field name="reason" label="Reason" maxlength="1000" required />
                            <button class="btn btn-danger">Cancel work</button>
                        </form>
                    </details>
                </section>
            @endcan
            <section class="card">
                <h2>Details</h2>
                <dl class="facts-list">
                    <div><dt>Type</dt><dd>{{ ucfirst($record->type) }}</dd></div>
                    @if ($record->ticket)
                        <div><dt>Ticket</dt><dd>@can('view', $record->ticket)<a class="text-link" href="{{ route('ticketing.tickets.show', $record->ticket) }}">{{ $record->ticket->ticket_no }}</a>@else{{ $record->ticket->ticket_no }}@endcan</dd></div>
                    @endif
                    @if ($record->schedule) <div><dt>Schedule</dt><dd>{{ $record->schedule->title }}</dd></div> @endif
                    <div><dt>Office</dt><dd>{{ $record->office?->name ?? 'Not set' }}</dd></div>
                    <div><dt>Requested by</dt><dd>{{ $record->requester->name }}</dd></div>
                    <div><dt>Technician</dt><dd>{{ $record->technician?->name ?? 'Nobody yet' }}</dd></div>
                    @if ($record->scheduled_date) <div><dt>Planned</dt><dd>{{ $record->scheduled_date->format('j M Y') }}</dd></div> @endif
                    @if ($record->completed_at) <div><dt>Completed</dt><dd>{{ $record->completed_at->format('j M Y, H:i') }}</dd></div> @endif
                    @if ($record->asset_id)
                        <div><dt>Asset</dt><dd><a class="text-link" href="{{ route('ticketing.assets.show', $record->asset_id) }}">{{ $asset?->label() ?? "#{$record->asset_id}" }}</a></dd></div>
                        <div><dt>Condition</dt><dd>{{ $record->condition_before ?? 'Not recorded' }}{{ $record->condition_after ? " before, {$record->condition_after} after" : '' }}</dd></div>
                    @endif
                </dl>
            </section>
            <section class="card">
                <h2>Cost (LKR)</h2>
                <table>
                    <tbody>
                        @foreach (['Labour' => $record->labour_cost, 'Parts' => $record->parts_cost, 'Other' => $record->other_cost] as $label => $cost)
                            <tr><td>{{ $label }}</td><td class="num">{{ number_format((float) $cost, 2) }}</td></tr>
                        @endforeach
                        <tr><td><strong>Total</strong></td><td class="num"><strong>{{ number_format($record->totalCost(), 2) }}</strong></td></tr>
                    </tbody>
                </table>
            </section>
        </aside>
    </div>
@endsection

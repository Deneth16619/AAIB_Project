@extends('ticketing.layout')

@section('title', $ticket->ticket_no)

@section('desk')
    <div class="cols">
        <div class="stack">
            <section class="card">
                <div class="actions mb-2">
                    <x-ticketing.status :status="$ticket->status" />
                    <x-ticketing.priority :priority="$ticket->priority" />
                    @if ($ticket->isOverdue()) <span class="badge s-overdue">Overdue</span> @endif
                </div>
                <h2>{{ $ticket->subject }}</h2>
                <p class="prose">{{ $ticket->description }}</p>
                <x-ticketing.files :files="$files" />
            </section>

            @if ($ticket->resolution && in_array($ticket->status->value, ['resolved', 'closed']))
                <section class="card">
                    <h2><i data-lucide="circle-check"></i> Resolution</h2>
                    <p class="prose">{{ $ticket->resolution }}</p>
                </section>
            @endif

            @can('rate', $ticket)
                <form class="card" method="POST" action="{{ route('ticketing.tickets.feedback', $ticket) }}">
                    @csrf
                    <h2>How was the service?</h2>
                    <div class="field rating" role="radiogroup" aria-label="Rating">
                        @foreach ([1 => 'Very poor', 2 => 'Poor', 3 => 'Fair', 4 => 'Good', 5 => 'Very good'] as $value => $text)
                            <label class="check"><input type="radio" name="rating" value="{{ $value }}" required @checked(old('rating') == $value)> {{ $text }}</label>
                        @endforeach
                    </div>
                    <x-ticketing.field name="comment" label="Comment (optional)" type="textarea" rows="2" maxlength="2000" />
                    <button class="btn">Send feedback</button>
                </form>
            @endcan

            <section class="card">
                <h2>History</h2>
                <ol class="timeline">
                    @foreach ($timeline as $event)
                        <li class="is-{{ $event['kind'] }}">
                            <span class="dot"><i data-lucide="{{ ['comment' => 'message-square', 'internal' => 'lock', 'assignment' => 'user-check', 'change' => 'pencil'][$event['kind']] ?? 'history' }}"></i></span>
                            <div><strong>{{ $event['who'] }}</strong> {{ $event['title'] }}
                                <time class="muted small" datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->format('j M Y, H:i') }}</time></div>
                            @if ($event['body'] || $event['files']->isNotEmpty())
                                <div class="bubble">
                                    @if ($event['body']) <div class="prose">{{ $event['body'] }}</div> @endif
                                    <x-ticketing.files :files="$event['files']" />
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>

            @can('comment', $ticket)
                <form class="card" method="POST" action="{{ route('ticketing.tickets.comments.store', $ticket) }}" enctype="multipart/form-data">
                    @csrf
                    <h2>Add a comment</h2>
                    <x-ticketing.field name="body" label="Comment" type="textarea" maxlength="5000" />
                    @can('ticket_attachments.create') <x-ticketing.uploads /> @endcan
                    <div class="actions">
                        <button class="btn btn-primary"><i data-lucide="send"></i> Send</button>
                        @can('seeInternal', $ticket)
                            <label class="check"><input type="checkbox" name="is_internal" value="1" @checked(old('is_internal'))> Internal note, hidden from the requester</label>
                        @endcan
                    </div>
                </form>
            @endcan
        </div>

        <aside class="stack">
            @if ($next || $officers->isNotEmpty() || $categories->isNotEmpty() || auth()->user()->can('claim', $ticket))
                <section class="card">
                    <h2>Actions</h2>
                    @can('claim', $ticket)
                        <form method="POST" action="{{ route('ticketing.tickets.claim', $ticket) }}" class="mb-3">
                            @csrf
                            <button class="btn btn-primary"><i data-lucide="user-check"></i> Take this ticket</button>
                        </form>
                    @endcan
                    @foreach ($next as $status)
                        @continue($status->value === 'in_progress' && ! $ticket->assigned_to)
                        @php($noteLabel = match (true) { $status->value === 'resolved' => 'How was it resolved?', in_array($status->value, config('ticketing.reason_required')) => 'Reason', default => null })
                        @if ($noteLabel)
                            <details class="action" @if (old('status') === $status->value) open @endif>
                                <summary>{{ $status->action() }}</summary>
                                <form method="POST" action="{{ route('ticketing.tickets.status', $ticket) }}">
                                    @csrf
                                    <input type="hidden" name="status" value="{{ $status->value }}">
                                    <x-ticketing.field name="note" id="note-{{ $status->value }}" :label="$noteLabel" type="textarea" rows="3" maxlength="5000" required />
                                    <button class="btn">{{ $status->action() }}</button>
                                </form>
                            </details>
                        @else
                            <form method="POST" action="{{ route('ticketing.tickets.status', $ticket) }}" class="mb-3">
                                @csrf
                                <input type="hidden" name="status" value="{{ $status->value }}">
                                <button class="btn btn-primary">{{ $status->action() }}</button>
                            </form>
                        @endif
                    @endforeach
                    @can('assign', $ticket)
                        <details class="action" @if (! $ticket->assigned_to && ! $ticket->assigned_department_id || $errors->has('officer_id')) open @endif>
                            <summary>{{ $ticket->assigned_to || $ticket->assigned_department_id ? 'Reassign' : 'Assign' }}</summary>
                            <form method="POST" action="{{ route('ticketing.tickets.assign', $ticket) }}">
                                @csrf
                                <x-ticketing.field name="officer_id" label="Officer" empty="Anyone in the department"
                                    :options="$officers->mapWithKeys(fn ($o) => [$o->id => $o->name.($o->department ? ', '.$o->department->name : '')])" />
                                <x-ticketing.field name="department_id" label="Department" empty="The officer's own department"
                                    :options="$departments->mapWithKeys(fn ($d) => [$d->id => $d->name.', '.$d->office->name])" />
                                <x-ticketing.field name="note" id="assign-note" label="Note for the officer (optional)" maxlength="1000" />
                                <button class="btn">Save assignment</button>
                            </form>
                        </details>
                    @endcan
                    @if ($categories->isNotEmpty() && ! $ticket->status->isFinished())
                        <details class="action">
                            <summary>Correct priority or category</summary>
                            <form method="POST" action="{{ route('ticketing.tickets.triage', $ticket) }}">
                                @csrf
                                <x-ticketing.field name="priority" label="Priority" :value="$ticket->priority->value" :options="collect(App\Enums\Ticketing\TicketPriority::cases())->mapWithKeys(fn ($p) => [$p->value => $p->label()])" />
                                <x-ticketing.field name="category_id" label="Category" :value="$ticket->category_id" :options="$categories->pluck('name', 'id')" />
                                <button class="btn">Save</button>
                            </form>
                        </details>
                    @endif
                </section>
            @endif

            <section class="card">
                <h2>Details</h2>
                <dl class="facts-list">
                    <div><dt>Category</dt><dd><i data-lucide="{{ $ticket->category->icon }}"></i> {{ $ticket->category->name }}</dd></div>
                    <div><dt>Requester</dt><dd>{{ $ticket->requester->name }}</dd></div>
                    <div><dt>Office</dt><dd>{{ collect([$ticket->office?->name, $ticket->department?->name])->filter()->join(', ') ?: 'Not set' }}</dd></div>
                    <div><dt>Assigned to</dt><dd>{{ collect([$ticket->officer?->name, $ticket->assignedDepartment?->name])->filter()->join(', ') ?: 'Nobody yet' }}</dd></div>
                    <div><dt>Submitted</dt><dd>{{ $ticket->created_at->format('j M Y, H:i') }}</dd></div>
                    @if (! $ticket->status->isFinished())
                        <div><dt>Target</dt><dd @class(['late' => $ticket->isOverdue()])>{{ $ticket->due_at?->format('j M Y, H:i') }}</dd></div>
                    @elseif ($ticket->resolved_at)
                        <div><dt>Resolved</dt><dd>{{ $ticket->resolved_at->format('j M Y, H:i') }}</dd></div>
                    @endif
                    @if ($ticket->feedback)
                        <div><dt>Feedback</dt><dd>{{ $ticket->feedback->rating }} of 5{{ $ticket->feedback->comment ? ": {$ticket->feedback->comment}" : '' }}</dd></div>
                    @endif
                </dl>
            </section>

            @if ($ticket->asset_id)
                <section class="card">
                    <h2>Asset</h2>
                    @if ($asset)
                        <dl class="facts-list">
                            <div><dt>Asset</dt><dd>{{ $asset->label() }}</dd></div>
                            <div><dt>Serial number</dt><dd>{{ $asset->serial ?? 'Not recorded' }}</dd></div>
                            <div><dt>Condition</dt><dd>{{ $asset->condition ?? 'Not recorded' }}</dd></div>
                            @if ($asset->warranty) <div><dt>Warranty until</dt><dd>{{ $asset->warranty }}</dd></div> @endif
                        </dl>
                    @else
                        <p>Asset #{{ $ticket->asset_id }} is not in the register.</p>
                    @endif
                    @can('maintenance.view') <p class="mt-2"><a class="text-link" href="{{ route('ticketing.assets.show', $ticket->asset_id) }}">Repair history</a></p> @endcan
                </section>
            @endif

            @can('maintenance.view')
                @php($mayCreate = auth()->user()->can('handle', $ticket) && ! $ticket->status->isFinished() && auth()->user()->can('create', App\Models\Ticketing\MaintenanceRecord::class))
                @if ($mayCreate || $records->isNotEmpty())
                    <section class="card">
                        <h2>Maintenance</h2>
                        @foreach ($records as $record)
                            <p class="mb-2"><a class="text-link" href="{{ route('ticketing.maintenance.show', $record) }}">{{ $record->title }}</a> <x-ticketing.status :status="$record->status" /></p>
                        @endforeach
                        @if ($mayCreate) <a class="btn" href="{{ route('ticketing.maintenance.create', ['ticket' => $ticket->id]) }}"><i data-lucide="wrench"></i> Create maintenance request</a> @endif
                    </section>
                @endif
            @endcan
        </aside>
    </div>
@endsection

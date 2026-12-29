<?php

namespace App\Http\Controllers\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Enums\Ticketing\TicketPriority;
use App\Enums\Ticketing\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ticketing\StoreTicketRequest;
use App\Models\Department;
use App\Models\Office;
use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketCategory;
use App\Policies\Ticketing\TicketPolicy;
use App\Services\Ticketing\Staff;
use App\Services\Ticketing\TicketService;
use App\Services\Ticketing\TicketTimeline;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TicketController extends Controller
{
    public function index(Request $request): View
    {
        return $this->list($request, 'Tickets', Ticket::visibleTo($request->user()));
    }

    public function mine(Request $request): View
    {
        return $this->list($request, 'My tickets', Ticket::where('requester_id', $request->user()->id));
    }

    /** The officer's own tickets and those waiting in the department. */
    public function assigned(Request $request): View
    {
        $user = $request->user();

        return $this->list($request, 'Assigned tickets', Ticket::where(fn (Builder $q) => $q
            ->where('assigned_to', $user->id)
            ->when($user->department_id, fn ($q, $id) => $q->orWhere(fn ($q) => $q->whereNull('assigned_to')->where('assigned_department_id', $id)))));
    }

    public function create(AssetRegister $assets): View
    {
        return view('ticketing.tickets.create', [
            'categories' => TicketCategory::where('is_active', true)->ordered()->get(),
            'assetsConnected' => $assets->isConnected(),
        ]);
    }

    public function store(StoreTicketRequest $request, TicketService $tickets): RedirectResponse
    {
        $ticket = $tickets->create($request->user(), $request->safe()->except('attachments'), $request->file('attachments', []));

        return redirect()->route('ticketing.tickets.show', $ticket)->with('status', "Ticket {$ticket->ticket_no} has been submitted.");
    }

    public function show(Request $request, Ticket $ticket, TicketPolicy $policy, TicketTimeline $timeline, AssetRegister $assets, Staff $staff): View
    {
        Gate::authorize('view', $ticket);
        $user = $request->user();
        $ticket->load('category', 'requester', 'office', 'department', 'officer', 'assignedDepartment', 'feedback');
        $mayDirect = $user->can('direct', $ticket);
        $mayAssign = $user->can('assign', $ticket);

        return view('ticketing.tickets.show', [
            'ticket' => $ticket,
            'timeline' => $timeline->for($ticket, $user),
            'files' => $user->can('ticket_attachments.view') ? $ticket->attachments()->whereNull('comment_id')->get() : collect(),
            'next' => $policy->nextStatuses($user, $ticket),
            'asset' => $ticket->asset_id ? $assets->find($ticket->asset_id) : null,
            'records' => $ticket->maintenanceRecords()->visibleTo($user)->with('technician')->latest('id')->get(),
            'officers' => $mayAssign ? $staff->officers() : collect(),
            'departments' => $mayAssign ? Department::where('is_active', true)->with('office')->orderBy('name')->get() : collect(),
            'categories' => $mayDirect ? TicketCategory::ordered()->get() : collect(),
        ]);
    }

    private function list(Request $request, string $title, Builder $query): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['open', 'overdue', ...array_column(TicketStatus::cases(), 'value')])],
            'priority' => ['nullable', Rule::enum(TicketPriority::class)],
            'category_id' => ['nullable', 'integer'],
            'office_id' => ['nullable', 'integer'],
        ]);

        $query
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = "%$term%";
                $q->where(fn ($q) => $q->whereLike('ticket_no', $like)->orWhereLike('subject', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $status) => match ($status) {
                'open' => $q->unfinished(),
                'overdue' => $q->overdue(),
                default => $q->where('tickets.status', $status),
            })
            ->when($filters['priority'] ?? null, fn ($q, $value) => $q->where('priority', $value))
            ->when($filters['category_id'] ?? null, fn ($q, $value) => $q->where('category_id', $value))
            ->when($filters['office_id'] ?? null, fn ($q, $value) => $q->where('tickets.office_id', $value));

        return view('ticketing.tickets.index', [
            'title' => $title,
            'tickets' => $query->with('category', 'requester', 'office', 'officer', 'assignedDepartment')
                ->latest('id')->paginate(config('ticketing.per_page'))->withQueryString(),
            'filters' => $filters,
            'categories' => TicketCategory::ordered()->pluck('name', 'id'),
            'offices' => $request->user()->hasPermission('tickets.view_all') || $request->user()->hasPermission('tickets.work')
                ? Office::orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }
}

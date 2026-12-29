<?php

namespace App\Http\Controllers\Ticketing;

use App\Enums\Ticketing\TicketPriority;
use App\Enums\Ticketing\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Ticketing\Ticket;
use App\Services\Ticketing\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;

/** Workflow steps on one ticket. TicketService checks who may take them. */
class TicketActionController extends Controller implements HasMiddleware
{
    public function __construct(private readonly TicketService $tickets) {}

    public static function middleware(): array
    {
        return ['can:view,ticket'];
    }

    public function assign(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'officer_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->tickets->assign($request->user(), $ticket, (int) ($data['officer_id'] ?? 0) ?: null, (int) ($data['department_id'] ?? 0) ?: null, $data['note'] ?? null);

        return $this->done($ticket, 'The assignment has been saved.');
    }

    public function claim(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->tickets->claim($request->user(), $ticket);

        return $this->done($ticket, 'The ticket is now yours.');
    }

    public function status(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(TicketStatus::class)],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->tickets->changeStatus($request->user(), $ticket, TicketStatus::from($data['status']), $data['note'] ?? null);

        return $this->done($ticket, "The ticket is now {$ticket->status->label()}.");
    }

    public function triage(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'priority' => ['required', Rule::enum(TicketPriority::class)],
            'category_id' => ['required', 'integer', 'exists:ticket_categories,id'],
        ]);
        $this->tickets->triage($request->user(), $ticket, TicketPriority::from($data['priority']), (int) $data['category_id']);

        return $this->done($ticket, 'Priority and category have been saved.');
    }

    public function feedback(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->tickets->rate($request->user(), $ticket, (int) $data['rating'], $data['comment'] ?? null);

        return $this->done($ticket, 'Thank you for your feedback.');
    }

    /** A user can lose sight of a ticket through their own action, e.g. by assigning it away. */
    private function done(Ticket $ticket, string $message): RedirectResponse
    {
        $to = auth()->user()->can('view', $ticket) ? route('ticketing.tickets.show', $ticket) : route('ticketing.tickets.index');

        return redirect($to)->with('status', $message);
    }
}

<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketComment;
use App\Services\Ticketing\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CommentController extends Controller
{
    /** Latest public comments on the tickets this user may see. Internal notes stay on the ticket page. */
    public function index(Request $request): View
    {
        return view('ticketing.comments.index', [
            'comments' => TicketComment::where('is_internal', false)
                ->whereHas('ticket', fn ($q) => $q->visibleTo($request->user()))
                ->with('ticket', 'user')->latest('id')->paginate(config('ticketing.per_page')),
        ]);
    }

    public function store(Request $request, Ticket $ticket, TicketService $tickets): RedirectResponse
    {
        Gate::authorize('view', $ticket);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'is_internal' => ['nullable', 'boolean'],
            'attachments' => ['nullable', 'array'],
            'attachments.*' => ['file'],
        ]);
        $files = $request->file('attachments', []);
        if ($files !== []) {
            Gate::authorize('ticket_attachments.create');
        }
        $tickets->comment($request->user(), $ticket, $data['body'] ?? null, $request->boolean('is_internal'), $files);

        return redirect()->route('ticketing.tickets.show', $ticket)->with('status', $request->boolean('is_internal') ? 'Internal note added.' : 'Comment added.');
    }
}

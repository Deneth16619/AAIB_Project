<?php

namespace App\Services\Ticketing;

use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketAssignment;
use App\Models\Ticketing\TicketComment;
use App\Models\Ticketing\TicketStatusHistory;
use App\Models\User;
use Illuminate\Support\Collection;

/** The history of a ticket as one list, oldest first, with internal notes only for those who may read them. */
class TicketTimeline
{
    public function for(Ticket $ticket, User $user): Collection
    {
        $internal = $user->can('seeInternal', $ticket);

        $status = $ticket->statusHistory()->with('changer')->get()->map(fn (TicketStatusHistory $h) => [
            'kind' => $h->from_status === $h->to_status ? 'change' : 'status',
            'at' => $h->created_at,
            'who' => $h->changed_by ? $h->changer->name : 'System',
            'title' => match (true) {
                $h->from_status === null => 'submitted the ticket',
                $h->from_status === $h->to_status => 'corrected the ticket',
                default => "changed the status from {$h->from_status->label()} to {$h->to_status->label()}",
            },
            'body' => $h->note,
            'files' => collect(),
            'order' => $h->from_status === null ? -1 : 1, // decides between events of the same second
        ]);

        $assignments = $ticket->assignments()->with('assigner', 'toUser', 'toDepartment')->get()->map(fn (TicketAssignment $a) => [
            'kind' => 'assignment',
            'at' => $a->created_at,
            'who' => $a->assigner->name,
            'title' => match (true) {
                $a->to_user_id === $a->assigned_by => 'took the ticket',
                $a->to_user_id !== null => ($a->from_user_id ? 'reassigned the ticket to ' : 'assigned the ticket to ').$a->toUser->name,
                default => "sent the ticket to {$a->toDepartment->name}",
            },
            'body' => $internal ? $a->note : null, // instructions between staff
            'files' => collect(),
            'order' => 0,
        ]);

        $comments = $user->can('ticket_comments.view')
            ? $ticket->comments()->when(! $internal, fn ($q) => $q->where('is_internal', false))->with('user', 'attachments')->get()->map(fn (TicketComment $c) => [
                'kind' => $c->is_internal ? 'internal' : 'comment',
                'at' => $c->created_at,
                'who' => $c->user->name,
                'title' => $c->is_internal ? 'wrote an internal note' : 'commented',
                'body' => $c->body,
                'files' => $user->can('ticket_attachments.view') ? $c->attachments : collect(),
                'order' => 2,
            ])
            : collect();

        return $status->toBase()->concat($assignments)->concat($comments)
            ->sortBy([fn ($a, $b) => [$a['at'], $a['order']] <=> [$b['at'], $b['order']]])->values();
    }
}

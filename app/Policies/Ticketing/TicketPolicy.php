<?php

namespace App\Policies\Ticketing;

use App\Enums\Ticketing\TicketStatus;
use App\Models\Ticketing\Ticket;
use App\Models\User;

/** Who may see and do what with a ticket. Pages, downloads and services all ask this class. */
class TicketPolicy
{
    /** Must match Ticket::scopeVisibleTo(). */
    public function view(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission('tickets.view_all')
            || $ticket->requester_id === $user->id
            || $this->inWorkScope($user, $ticket)
            || ($user->hasPermission('tickets.view_office') && $user->office_id && $ticket->office_id === $user->office_id);
    }

    /** Assign, reassign and correct the priority or category. */
    public function direct(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission('tickets.assign')
            && ($user->hasPermission('tickets.view_all') || ($user->office_id && $ticket->office_id === $user->office_id));
    }

    public function handle(User $user, Ticket $ticket): bool
    {
        return $this->direct($user, $ticket) || $this->isOfficer($user, $ticket);
    }

    public function seeInternal(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission('tickets.manage') && ($this->direct($user, $ticket) || $this->inWorkScope($user, $ticket));
    }

    public function comment(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission('ticket_comments.create')
            && ! in_array($ticket->status, [TicketStatus::Closed, TicketStatus::Rejected], true)
            && ($ticket->requester_id === $user->id || $this->direct($user, $ticket) || $this->inWorkScope($user, $ticket));
    }

    public function claim(User $user, Ticket $ticket): bool
    {
        return $ticket->assigned_to === null
            && in_array($ticket->status, [TicketStatus::Assigned, TicketStatus::Reopened], true)
            && $this->inWorkScope($user, $ticket);
    }

    public function assign(User $user, Ticket $ticket): bool
    {
        return $this->direct($user, $ticket)
            && ($ticket->status === TicketStatus::Assigned || $this->move($user, $ticket, TicketStatus::Assigned));
    }

    public function rate(User $user, Ticket $ticket): bool
    {
        return $ticket->requester_id === $user->id
            && in_array($ticket->status, [TicketStatus::Resolved, TicketStatus::Closed], true)
            && $ticket->feedback === null;
    }

    public function move(User $user, Ticket $ticket, TicketStatus $to): bool
    {
        $actors = config("ticketing.transitions.{$ticket->status->value}.{$to->value}", []);

        if (in_array('manager', $actors, true) && $this->direct($user, $ticket)) {
            return true;
        }
        if (in_array('officer', $actors, true) && $this->isOfficer($user, $ticket)) {
            return true;
        }

        return in_array('requester', $actors, true)
            && $ticket->requester_id === $user->id
            && ($ticket->status !== TicketStatus::Closed
                || $ticket->closed_at?->gte(now()->subDays(config('ticketing.reopen_window_days'))));
    }

    /** Statuses the user can move the ticket to now, without "assigned", which has its own form. */
    public function nextStatuses(User $user, Ticket $ticket): array
    {
        return array_values(array_filter(
            TicketStatus::cases(),
            fn (TicketStatus $to) => $to !== TicketStatus::Assigned && $this->move($user, $ticket, $to),
        ));
    }

    private function isOfficer(User $user, Ticket $ticket): bool
    {
        return $ticket->assigned_to === $user->id && $user->hasPermission('tickets.work') && $user->hasPermission('tickets.manage');
    }

    /** Assigned to the officer personally or to the officer's department. */
    private function inWorkScope(User $user, Ticket $ticket): bool
    {
        return $user->hasPermission('tickets.work')
            && ($ticket->assigned_to === $user->id
                || ($user->department_id && $ticket->assigned_department_id === $user->department_id));
    }
}

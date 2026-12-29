<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Enums\Ticketing\TicketPriority;
use App\Enums\Ticketing\TicketStatus;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Ticketing\Ticket;
use App\Models\Ticketing\TicketCategory;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Every change to a ticket. Each method locks the ticket, checks the rules again and records what happened. */
class TicketService
{
    public function __construct(
        private readonly Staff $staff,
        private readonly AttachmentService $attachments,
        private readonly AssetRegister $assets,
    ) {}

    /** @param array $data validated: subject, description, category_id, priority, asset_id */
    public function create(User $user, array $data, array $files = []): Ticket
    {
        $assetId = $data['asset_id'] ?? null;
        if ($assetId) {
            $asset = $this->assets->find((int) $assetId);
            $office = $this->assetOffice($user);
            if (! $asset || ($office !== null && $asset->officeId !== $office)) {
                $this->refuse('That asset is not registered to your office.', 'asset_id');
            }
        }

        return $this->withFiles($user, $files, function (Closure $store) use ($user, $data, $assetId) {
            $priority = TicketPriority::from($data['priority']);
            $ticket = Ticket::create([
                'ticket_no' => 'NEW-'.Str::random(30),
                'subject' => $data['subject'],
                'description' => $data['description'],
                'category_id' => $data['category_id'],
                'priority' => $priority,
                'status' => TicketStatus::Submitted,
                'requester_id' => $user->id,
                'office_id' => $user->office_id,
                'department_id' => $user->department_id,
                'asset_id' => $assetId ?: null,
                'due_at' => $this->dueAt($priority, now()),
            ]);
            // Taken from the primary key, so two people can never get the same number.
            $ticket->update(['ticket_no' => sprintf('TKT-%s-%06d', now()->year, $ticket->id)]);
            $this->history($ticket, null, TicketStatus::Submitted, $user);
            $store($ticket);
            AuditLog::record('ticket.created', $ticket, null, $ticket->only(['ticket_no', 'priority', 'category_id']));

            $critical = $priority === TicketPriority::Critical;
            $this->staff->notify(
                $critical ? $this->criticalRecipients($ticket) : $this->staff->ticketManagers($ticket->office_id),
                $critical ? 'critical' : 'created',
                ($critical ? 'Critical ticket ' : 'New ticket ').$ticket->ticket_no,
                $ticket->subject,
                $this->path($ticket),
                $user,
            );

            return $ticket;
        });
    }

    /** Assigns or reassigns to an officer, or to a whole department whose officers can then take it. */
    public function assign(User $user, Ticket $ticket, ?int $officerId, ?int $departmentId, ?string $note = null): void
    {
        $officers = $this->staff->officers();
        if ($officerId) {
            $officer = $officers->firstWhere('id', $officerId) ?? $this->refuse('Choose an active officer.', 'officer_id');
            if ($departmentId && $officer->department_id !== $departmentId) {
                $this->refuse("{$officer->name} does not belong to the chosen department.", 'officer_id');
            }
            $departmentId = $officer->department_id;
        } elseif (! $departmentId || ! Department::whereKey($departmentId)->where('is_active', true)->exists()) {
            $this->refuse('Choose an officer or a department.', 'officer_id');
        }

        $this->change($ticket, function (Ticket $ticket) use ($user, $officers, $officerId, $departmentId, $note) {
            Gate::forUser($user)->authorize('direct', $ticket);
            if (Gate::forUser($user)->denies('assign', $ticket)) {
                $this->refuse("A ticket that is {$this->lower($ticket->status)} cannot be assigned.");
            }
            $from = $ticket->status;
            $previous = $ticket->assigned_to;
            if ($from === TicketStatus::Assigned && $previous === $officerId && $ticket->assigned_department_id === $departmentId) {
                $this->refuse('The ticket is already assigned that way.', 'officer_id');
            }

            $this->recordAssignment($ticket, $officerId, $departmentId, $user, $note);
            $ticket->update(['assigned_to' => $officerId, 'assigned_department_id' => $departmentId, 'status' => TicketStatus::Assigned]);
            if ($from !== TicketStatus::Assigned) {
                $this->history($ticket, $from, TicketStatus::Assigned, $user);
            }

            $team = $officerId ? [$officerId] : $officers->where('department_id', $departmentId)->pluck('id')->all();
            $this->staff->notify($team, 'assigned', "{$ticket->ticket_no} assigned to ".($officerId ? 'you' : 'your department'), $ticket->subject, $this->path($ticket), $user);
            $this->staff->notify(array_diff([$ticket->requester_id], $team), 'status', "{$ticket->ticket_no} has been assigned", $ticket->subject, $this->path($ticket), $user);
            if ($previous !== $officerId) {
                $this->staff->notify([$previous], 'reassigned', "{$ticket->ticket_no} was given to someone else", $ticket->subject, route('ticketing.assigned.index', absolute: false), $user);
            }
        });
    }

    /** An officer takes a ticket from the department's queue. */
    public function claim(User $user, Ticket $ticket): void
    {
        $this->change($ticket, function (Ticket $ticket) use ($user) {
            if (Gate::forUser($user)->denies('claim', $ticket)) {
                $this->refuse('This ticket is no longer waiting in your department.');
            }
            $this->recordAssignment($ticket, $user->id, $user->department_id, $user, 'Taken from the department queue');
            $ticket->update(['assigned_to' => $user->id]);
        });
    }

    public function changeStatus(User $user, Ticket $ticket, TicketStatus $to, ?string $note = null): void
    {
        $note = trim((string) $note);

        $this->change($ticket, function (Ticket $ticket) use ($user, $to, $note) {
            if ($to === TicketStatus::Assigned || Gate::forUser($user)->denies('move', [$ticket, $to])) {
                $this->refuse("You cannot move this ticket from {$this->lower($ticket->status)} to {$this->lower($to)}.", 'status');
            }
            if ($to === TicketStatus::InProgress && ! $ticket->assigned_to) {
                $this->refuse('Assign the ticket to an officer before work starts.', 'status');
            }
            if ($note === '' && $to === TicketStatus::Resolved) {
                $this->refuse('Describe how the problem was resolved.', 'note');
            }
            if ($note === '' && in_array($to->value, config('ticketing.reason_required'), true)) {
                $this->refuse('Give a reason for this change.', 'note');
            }
            if ($to === TicketStatus::Resolved && $ticket->maintenanceRecords()->open()->exists()) {
                $this->refuse('Complete or cancel the linked maintenance work first.', 'status');
            }
            $this->applyStatus($ticket, $to, $user, $note);
        });
    }

    /** Corrects the priority or category. */
    public function triage(User $user, Ticket $ticket, TicketPriority $priority, int $categoryId): void
    {
        $this->change($ticket, function (Ticket $ticket) use ($user, $priority, $categoryId) {
            Gate::forUser($user)->authorize('direct', $ticket);
            if ($ticket->status->isFinished()) {
                $this->refuse('A finished ticket cannot be changed.');
            }

            $old = $ticket->only(['priority', 'category_id']);
            $changes = [];
            if ($ticket->priority !== $priority) {
                $changes[] = "Priority changed from {$ticket->priority->label()} to {$priority->label()}";
                $ticket->fill(['priority' => $priority, 'due_at' => $this->dueAt($priority, $ticket->created_at), 'overdue_notified_at' => null]);
            }
            if ($ticket->category_id !== $categoryId) {
                $names = TicketCategory::whereKey([$ticket->category_id, $categoryId])->pluck('name', 'id');
                $changes[] = "Category changed from {$names[$ticket->category_id]} to {$names[$categoryId]}";
                $ticket->category_id = $categoryId;
            }
            if ($changes === []) {
                $this->refuse('Nothing was changed.');
            }
            $ticket->save();
            $this->history($ticket, $ticket->status, $ticket->status, $user, implode('. ', $changes));
            AuditLog::record('ticket.triaged', $ticket, $old, $ticket->only(['priority', 'category_id']));

            if ($priority === TicketPriority::Critical && $old['priority'] !== $priority) {
                $this->staff->notify($this->criticalRecipients($ticket)->push($ticket->assigned_to), 'critical', "{$ticket->ticket_no} is now critical", $ticket->subject, $this->path($ticket), $user);
            }
        });
    }

    public function comment(User $user, Ticket $ticket, ?string $body, bool $internal = false, array $files = []): void
    {
        $body = trim((string) $body);
        if ($body === '' && $files === []) {
            $this->refuse('Write a comment or attach a file.', 'body');
        }

        $this->withFiles($user, $files, function (Closure $store) use ($user, $ticket, $body, $internal) {
            $ticket = Ticket::lockForUpdate()->findOrFail($ticket->id);
            if (Gate::forUser($user)->denies('comment', $ticket)) {
                $this->refuse('Comments are closed on this ticket.', 'body');
            }
            if ($internal) {
                Gate::forUser($user)->authorize('seeInternal', $ticket);
            }
            $comment = $ticket->comments()->create(['user_id' => $user->id, 'body' => $body, 'is_internal' => $internal]);
            $store($ticket, $comment);

            if (! $internal && $ticket->requester_id !== $user->id) {
                $ticket->first_response_at ??= now();
            }
            $ticket->touch(); // also saves first_response_at

            $title = ($internal ? 'Internal note on ' : 'New comment on ').$ticket->ticket_no;
            // Never tell the requester about an internal note.
            $people = $internal ? array_diff([$ticket->assigned_to], [$ticket->requester_id]) : [$ticket->assigned_to, $ticket->requester_id];
            $this->staff->notify($people, $internal ? 'internal' : 'comment', $title, $body ?: 'Files attached', $this->path($ticket), $user);
        });
    }

    public function rate(User $user, Ticket $ticket, int $rating, ?string $comment): void
    {
        $this->change($ticket, function (Ticket $ticket) use ($user, $rating, $comment) {
            if (Gate::forUser($user)->denies('rate', $ticket)) {
                $this->refuse('Only the requester can rate a ticket, once, after it is resolved.', 'rating');
            }
            $ticket->feedback()->create(['user_id' => $user->id, 'rating' => $rating, 'comment' => $comment]);
            AuditLog::record('ticket.rated', $ticket, null, ['rating' => $rating]);
            $this->staff->notify([$ticket->assigned_to], 'feedback', "{$ticket->ticket_no} was rated $rating of 5", $comment, $this->path($ticket), $user);
        });
    }

    /** The office whose assets this user may pick, or null for all offices. 0 means none. */
    public function assetOffice(User $user): ?int
    {
        $all = $user->hasPermission('tickets.work') || $user->hasPermission('tickets.view_all') || $user->hasPermission('maintenance.view_all');

        return $all ? null : (int) $user->office_id;
    }

    /** Hourly: tells the officer and managers once about each ticket past its target time. */
    public function notifyOverdue(): int
    {
        return $this->eachLocked(
            Ticket::overdue()->whereNull('overdue_notified_at'),
            fn (Ticket $t) => $t->isOverdue() && ! $t->overdue_notified_at,
            function (Ticket $ticket) {
                $this->staff->notify($this->staff->ticketManagers($ticket->office_id)->push($ticket->assigned_to), 'overdue', "{$ticket->ticket_no} is overdue", $ticket->subject, $this->path($ticket));
                $ticket->update(['overdue_notified_at' => now()]);
            },
        );
    }

    /** Hourly: closes resolved tickets nobody replied to. */
    public function autoClose(): int
    {
        $days = config('ticketing.auto_close_days');
        if ($days < 1 || ! in_array('system', config('ticketing.transitions.resolved.closed', []), true)) {
            return 0;
        }

        return $this->eachLocked(
            Ticket::where('status', TicketStatus::Resolved)->where('resolved_at', '<', now()->subDays($days)),
            fn (Ticket $t) => $t->status === TicketStatus::Resolved,
            fn (Ticket $t) => $this->applyStatus($t, TicketStatus::Closed, null, "Closed automatically after $days days without a reply"),
        );
    }

    private function eachLocked($query, Closure $stillTrue, Closure $work): int
    {
        $done = 0;
        foreach ($query->pluck('id') as $id) {
            $done += DB::transaction(function () use ($id, $stillTrue, $work) {
                $ticket = Ticket::lockForUpdate()->find($id);
                if (! $ticket || ! $stillTrue($ticket)) {
                    return 0;
                }
                $work($ticket);

                return 1;
            });
        }

        return $done;
    }

    private function applyStatus(Ticket $ticket, TicketStatus $to, ?User $user, string $note): void
    {
        $from = $ticket->status;
        $ticket->status = $to;
        match ($to) {
            TicketStatus::InProgress => $ticket->first_response_at ??= now(),
            TicketStatus::Resolved => $ticket->fill(['resolution' => $note, 'resolved_at' => now(), 'resolved_by' => $user?->id]),
            TicketStatus::Closed => $ticket->closed_at = now(),
            TicketStatus::Reopened => $ticket->fill([
                'resolved_at' => null, 'resolved_by' => null, 'closed_at' => null, 'overdue_notified_at' => null,
                'reopened_count' => $ticket->reopened_count + 1, 'due_at' => $this->dueAt($ticket->priority, now()),
            ]),
            default => null,
        };
        $ticket->save();
        $this->history($ticket, $from, $to, $user, $note);
        AuditLog::record('ticket.status_changed', $ticket, ['status' => $from], ['status' => $to]);

        $people = collect([$ticket->requester_id, $ticket->assigned_to]);
        if ($to === TicketStatus::Reopened) {
            $people = $people->merge($this->staff->ticketManagers($ticket->office_id));
        }
        $this->staff->notify($people, 'status', "{$ticket->ticket_no} is now {$this->lower($to)}", $note ?: $ticket->subject, $this->path($ticket), $user);
    }

    private function recordAssignment(Ticket $ticket, ?int $officerId, ?int $departmentId, User $by, ?string $note): void
    {
        $ticket->assignments()->create([
            'from_user_id' => $ticket->assigned_to, 'to_user_id' => $officerId,
            'from_department_id' => $ticket->assigned_department_id, 'to_department_id' => $departmentId,
            'assigned_by' => $by->id, 'note' => $note,
        ]);
        AuditLog::record('ticket.assigned', $ticket, $ticket->only(['assigned_to', 'assigned_department_id']), ['assigned_to' => $officerId, 'assigned_department_id' => $departmentId]);
    }

    private function history(Ticket $ticket, ?TicketStatus $from, TicketStatus $to, ?User $user, string $note = ''): void
    {
        $ticket->statusHistory()->create(['from_status' => $from, 'to_status' => $to, 'changed_by' => $user?->id, 'note' => $note ?: null]);
    }

    private function criticalRecipients(Ticket $ticket)
    {
        return $this->staff->ticketManagers($ticket->office_id)->toBase()->merge($this->staff->withRoles(config('ticketing.critical_roles')));
    }

    private function change(Ticket $ticket, Closure $work): void
    {
        DB::transaction(fn () => $work(Ticket::lockForUpdate()->findOrFail($ticket->id)));
        $ticket->refresh();
    }

    /** Runs $work in a transaction and deletes stored files again if it fails. */
    private function withFiles(User $user, array $files, Closure $work): mixed
    {
        $this->attachments->check($files);
        $written = [];
        try {
            // Not an arrow function: those copy $written, and the files would never be deleted.
            $store = function (Ticket $ticket, $comment = null) use ($files, $user, &$written) {
                $this->attachments->store($files, $ticket, $user, $comment, $written);
            };

            return DB::transaction(fn () => $work($store));
        } catch (Throwable $e) {
            $this->attachments->discard($written);

            throw $e;
        }
    }

    private function dueAt(TicketPriority $priority, CarbonInterface $from): CarbonInterface
    {
        return $from->copy()->addHours(config("ticketing.sla_hours.{$priority->value}"));
    }

    private function path(Ticket $ticket): string
    {
        return route('ticketing.tickets.show', $ticket, false);
    }

    private function lower(TicketStatus $status): string
    {
        return strtolower($status->label());
    }

    private function refuse(string $message, string $field = 'ticket'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

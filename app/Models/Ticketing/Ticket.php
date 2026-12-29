<?php

namespace App\Models\Ticketing;

use App\Enums\Ticketing\TicketPriority;
use App\Enums\Ticketing\TicketStatus;
use App\Models\Department;
use App\Models\Office;
use App\Models\User;
use App\Policies\Ticketing\TicketPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Change tickets only through TicketService, which records history, audit entries and notifications. */
#[UsePolicy(TicketPolicy::class)]
class Ticket extends Model
{
    protected $fillable = [
        'ticket_no', 'subject', 'description', 'category_id', 'priority', 'status', 'requester_id', 'office_id',
        'department_id', 'asset_id', 'assigned_to', 'assigned_department_id', 'due_at', 'first_response_at',
        'resolution', 'resolved_by', 'resolved_at', 'closed_at', 'reopened_count', 'overdue_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'priority' => TicketPriority::class,
            'status' => TicketStatus::class,
            'due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
            'overdue_notified_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function officer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function assignedDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'assigned_department_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TicketAssignment::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TicketComment::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TicketAttachment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(TicketStatusHistory::class);
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(TicketFeedback::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function isOverdue(): bool
    {
        return ! $this->status->isFinished() && $this->due_at?->isPast();
    }

    /** Only the tickets this user may see. Must match TicketPolicy::view(). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasPermission('tickets.view_all')) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('tickets.requester_id', $user->id);
            if ($user->hasPermission('tickets.work')) {
                $q->orWhere('tickets.assigned_to', $user->id);
                if ($user->department_id) {
                    $q->orWhere('tickets.assigned_department_id', $user->department_id);
                }
            }
            if ($user->hasPermission('tickets.view_office') && $user->office_id) {
                $q->orWhere('tickets.office_id', $user->office_id);
            }
        });
    }

    public function scopeUnfinished(Builder $query): void
    {
        $query->whereNotIn('tickets.status', TicketStatus::FINISHED);
    }

    public function scopeOverdue(Builder $query): void
    {
        $query->unfinished()->where('tickets.due_at', '<', now());
    }
}

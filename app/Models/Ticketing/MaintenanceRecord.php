<?php

namespace App\Models\Ticketing;

use App\Enums\Ticketing\MaintenanceStatus;
use App\Models\Office;
use App\Models\User;
use App\Policies\Ticketing\MaintenanceRecordPolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Change records only through MaintenanceService. Completed and cancelled records are final. */
#[UsePolicy(MaintenanceRecordPolicy::class)]
class MaintenanceRecord extends Model
{
    protected $fillable = [
        'record_no', 'type', 'title', 'description', 'status', 'ticket_id', 'schedule_id', 'asset_id', 'office_id',
        'requested_by', 'technician_id', 'scheduled_date', 'condition_before', 'condition_after',
        'labour_cost', 'parts_cost', 'other_cost', 'outcome', 'started_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => MaintenanceStatus::class,
            'scheduled_date' => 'date:Y-m-d',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(MaintenanceSchedule::class);
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(MaintenanceLog::class, 'record_id');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(MaintenancePart::class, 'record_id');
    }

    public function totalCost(): float
    {
        return (float) $this->labour_cost + (float) $this->parts_cost + (float) $this->other_cost;
    }

    /** Only the records this user may see. Must match MaintenanceRecordPolicy::view(). */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasPermission('maintenance.view_all')) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('maintenance_records.requested_by', $user->id)->orWhere('maintenance_records.technician_id', $user->id);
            if ($user->hasPermission('maintenance.assign') && $user->office_id) {
                $q->orWhere('maintenance_records.office_id', $user->office_id);
            }
        });
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('maintenance_records.status', MaintenanceStatus::OPEN);
    }
}

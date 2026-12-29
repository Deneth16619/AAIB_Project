<?php

namespace App\Models\Ticketing;

use App\Enums\Ticketing\Frequency;
use App\Models\Office;
use App\Models\User;
use App\Policies\Ticketing\MaintenanceSchedulePolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UsePolicy(MaintenanceSchedulePolicy::class)]
class MaintenanceSchedule extends Model
{
    protected $fillable = [
        'title', 'instructions', 'asset_id', 'office_id', 'technician_id', 'frequency', 'interval_count', 'start_date',
        'next_due_date', 'last_completed_date', 'lead_days', 'upcoming_alert_for', 'overdue_alert_for', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'frequency' => Frequency::class,
            'interval_count' => 'integer',
            'lead_days' => 'integer',
            'start_date' => 'date:Y-m-d',
            'next_due_date' => 'date:Y-m-d',
            'last_completed_date' => 'date:Y-m-d',
            'upcoming_alert_for' => 'date:Y-m-d',
            'overdue_alert_for' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class, 'schedule_id');
    }

    public function isOverdue(): bool
    {
        return $this->is_active && $this->next_due_date->lt(today());
    }

    public function isUpcoming(): bool
    {
        return $this->is_active && ! $this->isOverdue() && $this->next_due_date->lte(today()->addDays($this->lead_days));
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->hasPermission('maintenance.view_all')) {
            return;
        }

        $query->where(function (Builder $q) use ($user) {
            $q->where('maintenance_schedules.technician_id', $user->id);
            if ($user->hasPermission('maintenance.assign') && $user->office_id) {
                $q->orWhere('maintenance_schedules.office_id', $user->office_id);
            }
        });
    }
}

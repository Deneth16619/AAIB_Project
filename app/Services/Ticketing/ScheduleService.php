<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Enums\Ticketing\Frequency;
use App\Models\AuditLog;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ScheduleService
{
    public function __construct(
        private readonly MaintenanceService $maintenance,
        private readonly AssetRegister $assets,
        private readonly Staff $staff,
    ) {}

    /** Creates a schedule, or changes $schedule. */
    public function save(User $user, array $data, ?MaintenanceSchedule $schedule = null): MaintenanceSchedule
    {
        foreach (['asset_id', 'office_id', 'technician_id'] as $key) {
            $data[$key] = (int) ($data[$key] ?? 0) ?: null;
        }
        if ($data['asset_id']) {
            $asset = $this->assets->find($data['asset_id']) ?? $this->refuse('The asset is not in the asset register.', 'asset_id');
            $data['office_id'] ??= $asset->officeId;
        }
        $data['office_id'] ??= $user->office_id;
        if ($data['office_id'] !== $user->office_id && ! $user->hasPermission('maintenance.view_all')) {
            $this->refuse('You can only plan maintenance for your own office.', 'office_id');
        }
        if ($data['technician_id']) {
            $this->maintenance->technician($data['technician_id']);
        }

        return DB::transaction(function () use ($user, $data, $schedule) {
            if (! $schedule) {
                $schedule = MaintenanceSchedule::create($data + ['next_due_date' => $data['start_date'], 'created_by' => $user->id]);
                AuditLog::record('maintenance_schedule.created', $schedule, null, $schedule->only(['title', 'frequency', 'interval_count', 'start_date']));

                return $schedule;
            }

            $schedule = MaintenanceSchedule::lockForUpdate()->findOrFail($schedule->id);
            Gate::forUser($user)->authorize('update', $schedule);
            $old = $schedule->only(array_keys($data));
            $schedule->fill($data);
            // Only a new rhythm moves the next date, and finished work is not asked for again.
            if ($schedule->isDirty(['start_date', 'frequency', 'interval_count'])) {
                $schedule->next_due_date = $schedule->last_completed_date
                    ? Frequency::from($data['frequency'])->nextAfter(CarbonImmutable::parse($data['start_date']), (int) $data['interval_count'], $schedule->last_completed_date)
                    : $data['start_date'];
            }
            $schedule->save();
            AuditLog::record('maintenance_schedule.updated', $schedule, $old, $schedule->only(array_keys($data)));

            return $schedule;
        });
    }

    public function toggle(User $user, MaintenanceSchedule $schedule): MaintenanceSchedule
    {
        Gate::forUser($user)->authorize('update', $schedule);

        return DB::transaction(function () use ($schedule) {
            $schedule = MaintenanceSchedule::lockForUpdate()->findOrFail($schedule->id);
            $schedule->update(['is_active' => ! $schedule->is_active]);
            AuditLog::record($schedule->is_active ? 'maintenance_schedule.resumed' : 'maintenance_schedule.paused', $schedule);

            return $schedule;
        });
    }

    /** Opens the record for the current due date, or returns the one that is already open. */
    public function start(User $user, MaintenanceSchedule $schedule): MaintenanceRecord
    {
        return DB::transaction(function () use ($user, $schedule) {
            $schedule = MaintenanceSchedule::lockForUpdate()->findOrFail($schedule->id);
            Gate::forUser($user)->authorize('start', $schedule);

            return $schedule->records()->open()->first() ?? $this->maintenance->open($user, [
                'type' => 'preventive', 'title' => $schedule->title, 'description' => $schedule->instructions, 'schedule_id' => $schedule->id,
                'asset_id' => $schedule->asset_id, 'office_id' => $schedule->office_id, 'technician_id' => $schedule->technician_id,
                'scheduled_date' => $schedule->next_due_date,
            ]);
        });
    }

    /** Hourly: one upcoming and one overdue alert for each due date. Returns how many were sent. */
    public function sendAlerts(): int
    {
        $sent = 0;
        foreach (MaintenanceSchedule::where('is_active', true)->pluck('id') as $id) {
            $sent += DB::transaction(function () use ($id) {
                $schedule = MaintenanceSchedule::lockForUpdate()->find($id);
                $kind = match (true) {
                    $schedule->isOverdue() => 'overdue',
                    $schedule->isUpcoming() => 'upcoming',
                    default => null,
                };
                if (! $kind || $schedule->{"{$kind}_alert_for"}?->equalTo($schedule->next_due_date)) {
                    return 0;
                }
                $this->staff->notify(
                    $this->staff->maintenanceManagers($schedule->office_id)->push($schedule->technician_id),
                    "maintenance_$kind",
                    ucfirst($kind)." maintenance: {$schedule->title}",
                    'Due '.$schedule->next_due_date->format('j M Y'),
                    route('ticketing.schedules.index', absolute: false),
                );
                $schedule->update(["{$kind}_alert_for" => $schedule->next_due_date]);

                return 1;
            });
        }

        return $sent;
    }

    private function refuse(string $message, string $field): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

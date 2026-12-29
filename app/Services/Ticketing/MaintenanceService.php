<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Enums\Ticketing\MaintenanceStatus;
use App\Enums\Ticketing\PartStatus;
use App\Models\AuditLog;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Models\Ticketing\Ticket;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Maintenance work. Completed and cancelled records are final: no method changes them again. */
class MaintenanceService
{
    public function __construct(private readonly Staff $staff, private readonly AssetRegister $assets) {}

    /** @param array $data validated: title, description, ticket_id, asset_id, office_id, technician_id, scheduled_date */
    public function create(User $user, array $data): MaintenanceRecord
    {
        Gate::forUser($user)->authorize('create', MaintenanceRecord::class);
        $data = array_map(fn ($value) => $value ?: null, $data) + [
            'description' => null, 'ticket_id' => null, 'asset_id' => null, 'office_id' => null, 'technician_id' => null, 'scheduled_date' => null,
        ];

        return DB::transaction(function () use ($user, $data) {
            if ($data['ticket_id']) {
                $ticket = Ticket::lockForUpdate()->findOrFail($data['ticket_id']);
                Gate::forUser($user)->authorize('handle', $ticket);
                if ($ticket->status->isFinished()) {
                    $this->refuse('The ticket is already finished. Reopen it first.');
                }
                $data['asset_id'] ??= $ticket->asset_id;
                $data['office_id'] = $ticket->office_id ?? $data['office_id'];
            }

            $everywhere = $user->hasPermission('maintenance.view_all');
            $mayDirect = $user->hasPermission('maintenance.assign');
            if ($data['technician_id'] && (int) $data['technician_id'] !== $user->id && ! $mayDirect) {
                $this->refuse('You can only take the work yourself or leave it unassigned.', 'technician_id');
            }
            $record = $this->open($user, ['type' => 'corrective'] + $data);
            if (! $data['ticket_id'] && $mayDirect && ! $everywhere && $record->office_id !== $user->office_id) {
                $this->refuse('You can only create maintenance work for your own office.', 'office_id');
            }
            if ($data['ticket_id'] && $record->asset_id && ! $ticket->asset_id) {
                $ticket->update(['asset_id' => $record->asset_id]);
            }

            return $record;
        });
    }

    /** Creates the record itself. Also used for scheduled work. Call it inside a transaction. */
    public function open(User $user, array $data): MaintenanceRecord
    {
        if ($data['asset_id']) {
            $asset = $this->assets->find((int) $data['asset_id']) ?? $this->refuse('The asset is not in the asset register.', 'asset_id');
            $data['condition_before'] = $asset->condition;
            $data['office_id'] ??= $asset->officeId;
        }
        if ($data['technician_id']) {
            $this->technician((int) $data['technician_id']);
        }
        $data['office_id'] ??= $user->office_id;

        $record = MaintenanceRecord::create($data + [
            'record_no' => 'NEW-'.Str::random(30),
            'requested_by' => $user->id,
            'status' => $data['technician_id'] ? MaintenanceStatus::Assigned : MaintenanceStatus::Requested,
        ]);
        $record->update(['record_no' => sprintf('MNT-%s-%06d', now()->year, $record->id)]);
        $this->log($record, 'status', $record->technician_id ? 'Requested and assigned' : 'Requested', $user);
        AuditLog::record('maintenance.created', $record, null, $record->only(['record_no', 'type', 'ticket_id', 'asset_id']));

        $record->technician_id
            ? $this->tell($record, [$record->technician_id], 'assigned to you', $user)
            : $this->tell($record, $this->staff->maintenanceManagers($record->office_id), 'needs a technician', $user);

        return $record;
    }

    public function assign(User $user, MaintenanceRecord $record, int $technicianId): void
    {
        $technician = $this->technician($technicianId);
        $this->change($record, $user, 'assign', function (MaintenanceRecord $record) use ($user, $technician) {
            if ($record->technician_id === $technician->id) {
                $this->refuse("{$technician->name} is already the technician.", 'technician_id');
            }
            $old = $record->only('technician_id');
            $record->update([
                'technician_id' => $technician->id,
                'status' => $record->status === MaintenanceStatus::Requested ? MaintenanceStatus::Assigned : $record->status,
            ]);
            $this->log($record, 'status', "Technician: {$technician->name}", $user);
            AuditLog::record('maintenance.assigned', $record, $old, $record->only('technician_id'));
            $this->tell($record, [$technician->id], 'assigned to you', $user);
        });
    }

    public function start(User $user, MaintenanceRecord $record): void
    {
        $this->change($record, $user, 'work', function (MaintenanceRecord $record) use ($user) {
            if ($record->status !== MaintenanceStatus::Assigned) {
                $this->refuse($record->status === MaintenanceStatus::Requested ? 'Assign a technician first.' : 'Work has already started.');
            }
            $record->update(['status' => MaintenanceStatus::InProgress, 'started_at' => now()]);
            $this->log($record, 'status', 'Work started', $user);
            AuditLog::record('maintenance.started', $record);
        });
    }

    /** Adds an inspection, repair or cost entry. Entries are never edited afterwards. */
    public function addEntry(User $user, MaintenanceRecord $record, string $type, string $body, ?string $costType = null, float $amount = 0): void
    {
        $this->change($record, $user, 'work', function (MaintenanceRecord $record) use ($user, $type, $body, $costType, $amount) {
            if ($record->status !== MaintenanceStatus::InProgress) {
                $this->refuse('Start the work before recording details.');
            }
            if ($type !== 'cost') {
                $this->log($record, $type, $body, $user);

                return;
            }
            $this->log($record, 'cost', $body, $user, $costType, $amount);
            $record->update(["{$costType}_cost" => $record->logs()->where('cost_type', $costType)->sum('amount')]);
            AuditLog::record('maintenance.cost_added', $record, null, ['cost_type' => $costType, 'amount' => $amount]);
        });
    }

    public function complete(User $user, MaintenanceRecord $record, string $outcome, ?string $condition): void
    {
        $this->change($record, $user, 'work', function (MaintenanceRecord $record) use ($user, $outcome, $condition) {
            if ($record->status !== MaintenanceStatus::InProgress) {
                $this->refuse('Start the work before completing it.');
            }
            if (! $record->logs()->whereIn('entry_type', ['inspection', 'repair'])->exists()) {
                $this->refuse('Record at least one inspection or repair first.');
            }
            if ($record->parts()->whereIn('status', [PartStatus::Requested, PartStatus::Approved])->exists()) {
                $this->refuse('Issue or cancel the outstanding spare parts first.');
            }
            if ($record->asset_id) {
                if (! in_array($condition, config('ticketing.asset_conditions'), true)) {
                    $this->refuse('Choose the condition of the asset after the work.', 'condition_after');
                }
                $this->assets->updateCondition($record->asset_id, $condition, $user, $record->record_no);
            } else {
                $condition = null;
            }
            $record->update(['status' => MaintenanceStatus::Completed, 'outcome' => $outcome, 'condition_after' => $condition, 'completed_at' => now()]);
            $this->log($record, 'status', 'Completed', $user);
            AuditLog::record('maintenance.completed', $record, ['condition' => $record->condition_before], ['condition' => $condition]);

            if ($record->schedule_id) {
                $schedule = MaintenanceSchedule::lockForUpdate()->find($record->schedule_id);
                $after = $record->scheduled_date?->gt(today()) ? $record->scheduled_date : today();
                $schedule->update([
                    'last_completed_date' => today(),
                    'next_due_date' => $schedule->frequency->nextAfter($schedule->start_date, $schedule->interval_count, $after),
                ]);
            }
            $this->tell($record, [$record->requested_by, $record->ticket?->assigned_to], 'is completed', $user);
        });
    }

    public function cancel(User $user, MaintenanceRecord $record, string $reason): void
    {
        $this->change($record, $user, 'work', function (MaintenanceRecord $record) use ($user, $reason) {
            if ($record->parts()->whereIn('status', [PartStatus::Requested, PartStatus::Approved, PartStatus::Issued])->exists()) {
                $this->refuse('Cancel the open part requests and return issued parts first.');
            }
            $old = $record->only('status');
            $record->update(['status' => MaintenanceStatus::Cancelled, 'outcome' => $reason]);
            $this->log($record, 'status', "Cancelled: $reason", $user);
            AuditLog::record('maintenance.cancelled', $record, $old, $record->only('status'));
            $this->tell($record, [$record->requested_by, $record->technician_id], 'was cancelled', $user);
        });
    }

    public function log(MaintenanceRecord $record, string $type, string $body, ?User $user, ?string $costType = null, float $amount = 0): void
    {
        $record->logs()->create(['entry_type' => $type, 'body' => $body, 'user_id' => $user?->id, 'cost_type' => $costType, 'amount' => $amount]);
    }

    /** Checks that the person may be given maintenance work. */
    public function technician(int $id): User
    {
        return $this->staff->technicians()->firstWhere('id', $id) ?? $this->refuse('Choose an active technician.', 'technician_id');
    }

    private function change(MaintenanceRecord $record, User $user, string $ability, Closure $work): void
    {
        DB::transaction(function () use ($record, $user, $ability, $work) {
            $locked = MaintenanceRecord::lockForUpdate()->findOrFail($record->id);
            if (! $locked->status->isOpen()) {
                $this->refuse('This record is '.strtolower($locked->status->label()).' and can no longer be changed.');
            }
            Gate::forUser($user)->authorize($ability, $locked);
            $work($locked);
        });
        $record->refresh();
    }

    private function tell(MaintenanceRecord $record, iterable $people, string $what, User $actor): void
    {
        $this->staff->notify($people, 'maintenance', "{$record->record_no} $what", $record->title, route('ticketing.maintenance.show', $record, false), $actor);
    }

    private function refuse(string $message, string $field = 'record'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

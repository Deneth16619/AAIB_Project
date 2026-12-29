<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\StockService;
use App\Enums\ApprovalStatus;
use App\Enums\Ticketing\MaintenanceStatus;
use App\Enums\Ticketing\PartStatus;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Ticketing\MaintenancePart;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Spare parts: requested, approved, issued, returned. Quantities change only through StockService.
 * Each request also appears in the shared approval_requests, and a decision made there counts here too.
 */
class PartService
{
    public function __construct(
        private readonly MaintenanceService $maintenance,
        private readonly StockService $stock,
        private readonly Staff $staff,
    ) {}

    public function request(User $user, MaintenanceRecord $record, int $itemId, int $quantity, ?string $note): MaintenancePart
    {
        $item = $this->stock->find($itemId) ?? $this->refuse('Choose a spare part from the list.', 'item_id');

        return DB::transaction(function () use ($user, $record, $item, $quantity, $note) {
            $record = MaintenanceRecord::lockForUpdate()->findOrFail($record->id);
            Gate::forUser($user)->authorize('work', $record);
            if ($record->status !== MaintenanceStatus::InProgress) {
                $this->refuse('Start the work before requesting parts.');
            }
            $part = $record->parts()->create([
                'inventory_item_id' => $item->id, 'item_name' => $item->name, 'quantity' => $quantity, 'unit_cost' => $item->unitCost,
                'status' => PartStatus::Requested, 'note' => $note, 'requested_by' => $user->id,
            ]);
            $summary = "$quantity × {$item->name} for {$record->record_no}";

            $approval = ApprovalRequest::create([
                'approvable_type' => $part->getMorphClass(), 'approvable_id' => $part->id, 'requested_by' => $user->id,
                'office_id' => $record->office_id, 'title' => "Spare part: $summary", 'reason' => $note, 'status' => ApprovalStatus::Pending,
            ]);
            $approval->steps()->create([
                'step_order' => 1, 'status' => ApprovalStatus::Pending,
                'role_id' => Role::where('slug', config('ticketing.parts_approver_role'))->value('id'),
            ]);
            $part->update(['approval_request_id' => $approval->id]);

            $this->maintenance->log($record, 'status', "Part requested: $quantity × {$item->name}", $user);
            AuditLog::record('maintenance_part.requested', $part, null, ['item' => $item->name, 'quantity' => $quantity]);
            $this->staff->notify($this->staff->maintenanceManagers($record->office_id, 'maintenance_parts.approve'), 'parts', "Spare part request for {$record->record_no}", $summary, $this->path($record), $user);

            return $part;
        });
    }

    public function decide(User $user, MaintenancePart $part, bool $approve, ?string $note = null): void
    {
        if (! $approve && ! $note) {
            $this->refuse('Give a reason for the rejection.', 'note');
        }
        $this->change($user, $part, 'approveParts', [PartStatus::Requested], function (MaintenancePart $part) use ($user, $approve, $note) {
            $this->applyDecision($part, $approve ? PartStatus::Approved : PartStatus::Rejected, $user, $note);
            $this->closeApproval($part, $approve ? ApprovalStatus::Approved : ApprovalStatus::Rejected, $user, $note);
        });
    }

    public function issue(User $user, MaintenancePart $part): void
    {
        if (! $this->stock->canTransact()) {
            $this->refuse('Parts cannot be issued until the inventory module provides its stock service.');
        }
        $this->change($user, $part, 'work', [PartStatus::Approved], function (MaintenancePart $part, MaintenanceRecord $record) use ($user) {
            $item = $this->stock->find($part->inventory_item_id) ?? $this->refuse('The item is no longer in the inventory.');
            $part->update([
                'stock_reference' => $this->stock->issue($part->inventory_item_id, $part->quantity, $record->record_no, $user),
                'status' => PartStatus::Issued, 'unit_cost' => $item->unitCost, 'issued_by' => $user->id, 'issued_at' => now(),
            ]);
        });
    }

    public function returnToStock(User $user, MaintenancePart $part): void
    {
        $this->change($user, $part, 'work', [PartStatus::Issued], fn (MaintenancePart $part, MaintenanceRecord $record) => $part->update([
            'return_reference' => $this->stock->returnStock($part->inventory_item_id, $part->quantity, $record->record_no, $user),
            'status' => PartStatus::Returned, 'returned_at' => now(),
        ]));
    }

    public function cancel(User $user, MaintenancePart $part): void
    {
        $this->change($user, $part, 'work', [PartStatus::Requested, PartStatus::Approved], function (MaintenancePart $part) use ($user) {
            $pending = $part->status === PartStatus::Requested;
            $part->update(['status' => PartStatus::Cancelled]);
            if ($pending) {
                $this->closeApproval($part, ApprovalStatus::Cancelled, $user, 'Cancelled by the technician');
            }
        });
    }

    /** Called when an approval request changes, so a decision on Member 01's approvals page reaches the part. */
    public function syncFromApproval(ApprovalRequest $approval): void
    {
        $status = match ($approval->status) {
            ApprovalStatus::Approved => PartStatus::Approved,
            ApprovalStatus::Rejected => PartStatus::Rejected,
            ApprovalStatus::Cancelled => PartStatus::Cancelled,
            default => null,
        };
        if (! $status) {
            return;
        }

        DB::transaction(function () use ($approval, $status) {
            $part = MaintenancePart::lockForUpdate()->find($approval->approvable_id);
            if ($part?->status !== PartStatus::Requested) {
                return; // already decided on this side
            }
            $step = $approval->steps()->whereNotNull('decided_by')->get()->last();
            $decider = User::find($step?->decided_by ?? auth()->id());
            $this->applyDecision($part, $status, $decider, $step?->comment);
            $this->maintenance->log($part->record, 'status', "Part {$status->value}: {$part->quantity} × {$part->item_name}", $decider);
        });
    }

    private function applyDecision(MaintenancePart $part, PartStatus $status, ?User $by, ?string $note): void
    {
        if ($status === PartStatus::Approved && $part->requested_by === $by?->id) {
            $this->refuse('Someone else must approve a part you requested.');
        }
        $part->update(['status' => $status, 'decided_by' => $by?->id, 'decided_at' => now(), 'decision_note' => $note]);
        $this->staff->notify([$part->requested_by], 'parts', "Spare part {$status->value} for {$part->record->record_no}", "{$part->quantity} × {$part->item_name}", $this->path($part->record), $by);
    }

    private function closeApproval(MaintenancePart $part, ApprovalStatus $status, User $by, ?string $note): void
    {
        $part->approvalRequest?->steps()->where('status', ApprovalStatus::Pending)
            ->update(['status' => $status, 'decided_by' => $by->id, 'decided_at' => now(), 'comment' => $note]);
        $part->approvalRequest?->update(['status' => $status, 'completed_at' => now()]);
    }

    /** Locks the record and part, checks both, runs $work and brings the parts cost up to date. */
    private function change(User $user, MaintenancePart $part, string $ability, array $expected, Closure $work): void
    {
        DB::transaction(function () use ($user, $part, $ability, $expected, $work) {
            $record = MaintenanceRecord::lockForUpdate()->findOrFail($part->record_id);
            Gate::forUser($user)->authorize($ability, $record);
            $part = MaintenancePart::lockForUpdate()->findOrFail($part->id);
            if (! in_array($part->status, $expected, true)) {
                $this->refuse('This part is already '.strtolower($part->status->label()).'.');
            }
            $old = $part->only('status');
            $work($part, $record);

            $cost = $record->parts()->where('status', PartStatus::Issued)->sum(DB::raw('quantity * unit_cost'));
            $record->update(['parts_cost' => $cost]);
            $this->maintenance->log($record, 'status', "Part {$part->status->value}: {$part->quantity} × {$part->item_name}", $user);
            AuditLog::record("maintenance_part.{$part->status->value}", $part, $old, $part->only(['status', 'stock_reference', 'return_reference']));
        });
    }

    private function path(MaintenanceRecord $record): string
    {
        return route('ticketing.maintenance.show', $record, false);
    }

    private function refuse(string $message, string $field = 'part'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

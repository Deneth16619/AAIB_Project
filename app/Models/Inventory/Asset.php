<?php

namespace App\Models\Inventory;

use App\Models\AuditLog;
use App\Models\Office;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Asset extends Model
{
    /** Office and status are left out: they change only through the methods below. */
    protected $fillable = [
        'item_category_id', 'code', 'name', 'serial_no',
        'purchase_date', 'purchase_cost', 'warranty_until', 'description',
    ];

    protected $attributes = ['status' => 'available'];

    protected function casts(): array
    {
        return [
            'status' => AssetStatus::class,
            'purchase_date' => 'date:Y-m-d',
            'purchase_cost' => 'decimal:2',
            'warranty_until' => 'date:Y-m-d',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'item_category_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class)->whereNull('returned_at');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(AssetTransfer::class);
    }

    public function maintenance(): HasMany
    {
        return $this->hasMany(AssetMaintenance::class);
    }

    public function openMaintenance(): HasOne
    {
        return $this->hasOne(AssetMaintenance::class)->whereNull('completed_on');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(AssetDocument::class);
    }

    public function assignTo(User $holder, User $by, ?string $note = null): void
    {
        $this->change('asset.assigned', function (self $asset) use ($holder, $by, $note) {
            $asset->mustBeAvailable();

            if (! $holder->is_active || $holder->office_id !== $asset->office_id) {
                $this->fail('user_id', "Choose an active employee of {$asset->office->name}.");
            }

            $asset->assignments()->create([
                'active_asset_id' => $asset->id, 'user_id' => $holder->id,
                'assigned_by' => $by->id, 'assigned_at' => now(), 'note' => $note,
            ]);

            return ['user_id' => $holder->id, 'note' => $note];
        });
    }

    public function takeBack(User $by, ?string $note = null): void
    {
        $this->change('asset.returned', function (self $asset) use ($by, $note) {
            $assignment = $asset->activeAssignment()->first() ?? $this->fail('status', 'This asset is not assigned to anyone.');
            $assignment->update([
                'active_asset_id' => null, 'returned_to' => $by->id, 'returned_at' => now(), 'return_note' => $note,
            ]);

            return ['user_id' => $assignment->user_id, 'note' => $note];
        });
    }

    public function transferTo(Office $office, User $by, ?string $note = null): void
    {
        $this->change('asset.transferred', function (self $asset) use ($office, $by, $note) {
            $asset->mustBeAvailable();

            if ($office->id === $asset->office_id) {
                $this->fail('to_office_id', "The asset is already at {$office->name}.");
            }

            $asset->transfers()->create([
                'from_office_id' => $asset->office_id, 'to_office_id' => $office->id,
                'transferred_by' => $by->id, 'transferred_at' => now(), 'note' => $note,
            ]);
            $change = ['from_office_id' => $asset->office_id, 'to_office_id' => $office->id, 'note' => $note];
            $asset->office_id = $office->id;

            return $change;
        });
    }

    /** An assigned asset can be repaired too. It stays assigned to the same person. */
    public function startMaintenance(array $data, User $by): void
    {
        $this->change('asset.maintenance_started', function (self $asset) use ($data, $by) {
            if ($asset->openMaintenance()->exists()) {
                $this->fail('status', 'This asset is already in maintenance.');
            }

            $asset->maintenance()->create($data + ['started_by' => $by->id]);

            return $data;
        });
    }

    public function completeMaintenance(array $data, User $by): void
    {
        $this->change('asset.maintenance_completed', function (self $asset) use ($data, $by) {
            $record = $asset->openMaintenance()->first() ?? $this->fail('status', 'This asset is not in maintenance.');

            if ($data['completed_on'] < $record->started_on->format('Y-m-d')) {
                $this->fail('completed_on', "The completion date cannot be before {$record->started_on->format('Y-m-d')}.");
            }

            $record->update($data + ['completed_by' => $by->id]);

            return $data;
        });
    }

    /**
     * Runs one change on the locked asset, works out its new status, and writes the audit log,
     * all in one database transaction. The change returns the values to log.
     */
    private function change(string $action, Closure $change): void
    {
        DB::transaction(function () use ($action, $change) {
            $asset = self::whereKey($this->id)->lockForUpdate()->sole();
            $values = $change($asset);

            $asset->status = match (true) {
                $asset->openMaintenance()->exists() => AssetStatus::Maintenance,
                $asset->activeAssignment()->exists() => AssetStatus::Assigned,
                default => AssetStatus::Available,
            };
            $asset->save();
            AuditLog::record($action, $asset, null, $values);
        });

        $this->refresh();
    }

    private function mustBeAvailable(): void
    {
        if ($this->openMaintenance()->exists()) {
            $this->fail('status', 'This asset is in maintenance. Complete the maintenance first.');
        }

        if ($this->activeAssignment()->exists()) {
            $this->fail('status', 'This asset is assigned. Return it first.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

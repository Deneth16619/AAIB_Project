<?php

namespace App\Models\Inventory\Concerns;

use App\Models\AuditLog;
use BackedEnum;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait ChangesStatus
{
    /**
     * Moves the record to a new status, with any stock work, in one database transaction.
     * The row is locked, so a double click or a second user cannot do the same step twice.
     */
    private function changeStatus(BackedEnum $from, BackedEnum $to, array $data, string $action, ?Closure $work = null): void
    {
        DB::transaction(function () use ($from, $to, $data, $action, $work) {
            $current = self::whereKey($this->id)->lockForUpdate()->sole();

            if ($current->status !== $from) {
                throw ValidationException::withMessages(['status' => "This was already changed. Its status is now: {$current->status->label()}."]);
            }

            if ($work) {
                $work($current);
            }

            $current->update(['status' => $to] + $data);
            AuditLog::record($action, $current, ['status' => $from->value], ['status' => $to->value]);
        });

        $this->refresh();
    }
}

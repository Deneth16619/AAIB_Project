<?php

namespace App\Http\Controllers\Core\Concerns;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

trait SavesWithAudit
{
    /** Saves the model and its audit log together. Nothing is logged if nothing changed. */
    protected function saveWithAudit(Model $model, array $data, string $action): void
    {
        DB::transaction(function () use ($model, $data, $action) {
            $isNew = ! $model->exists;
            $model->fill($data);
            $new = $isNew ? $data : $model->getDirty();

            if ($new === []) {
                return;
            }

            $old = $isNew ? null : Arr::only($model->getRawOriginal(), array_keys($new));
            $model->save();

            // Hidden fields, such as passwords, must never reach the log.
            AuditLog::record(
                $action, $model,
                $old === null ? null : Arr::except($old, $model->getHidden()),
                Arr::except($new, $model->getHidden()),
            );
        });
    }
}

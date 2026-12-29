<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\FiltersByDate;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Read only: there is no route that changes or deletes a log. */
class AuditLogController extends Controller
{
    use FiltersByDate;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'user' => ['nullable', 'integer'],
            'action' => ['nullable', 'string', 'max:100'],
        ] + $this->dateRules()) + ['user' => null, 'action' => null, 'from' => null, 'to' => null];

        $logs = AuditLog::with('user')
            ->when($filters['user'], fn ($query, $id) => $query->where('user_id', $id))
            ->when($filters['action'], fn ($query, $action) => $query->where('action', $action));

        return view('core.audit-logs.index', [
            'logs' => $this->betweenDates($logs, 'created_at', $filters)->latest('id')->paginate(25)->withQueryString()
                ->through(fn (AuditLog $log) => $log->setAttribute('changes_list', $this->changes($log))),
            'filters' => $filters,
            'users' => User::orderBy('name')->pluck('name', 'id'),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action', 'action'),
        ]);
    }

    /** Field => [old, new], as text. */
    private function changes(AuditLog $log): array
    {
        $old = $log->old_values ?? [];
        $new = $log->new_values ?? [];

        return collect(array_keys($old + $new))
            ->mapWithKeys(fn ($field) => [$field => [
                $this->text($field, $old[$field] ?? null), $this->text($field, $new[$field] ?? null),
            ]])->all();
    }

    private function text(string|int $field, mixed $value): string
    {
        return match (true) {
            $value === null, $value === [] => '',
            // Secrets are never logged on purpose. This hides them if a module does so by mistake.
            Str::contains((string) $field, ['password', 'token', 'secret'], ignoreCase: true) => 'hidden',
            is_bool($value) => $value ? 'yes' : 'no',
            is_array($value) && array_is_list($value) && array_filter($value, 'is_array') === [] => implode(', ', $value),
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $value,
        };
    }
}

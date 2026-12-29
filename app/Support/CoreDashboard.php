<?php

namespace App\Support;

use App\Enums\ApprovalStatus;
use App\Enums\LoginStatus;
use App\Enums\RegistrationStatus;
use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\Office;
use App\Models\User;
use App\Services\ApprovalService;

/** The Core part of the dashboard. Each number is read only if the user may see it. */
class CoreDashboard
{
    public function __construct(private ApprovalService $approvals) {}

    public function for(User $user): array
    {
        $totals = [];

        if ($user->can('users.view')) {
            $totals[] = $this->total('Active users', User::where('is_active', true)->count(), 'core.users.index', ['status' => 'active']);
        }

        if ($user->can('offices.view')) {
            $totals[] = $this->total('Active offices', Office::where('is_active', true)->count(), 'core.offices.index', ['status' => 'active']);
        }

        if ($user->can('registrations.approve') && $user->can('users.view')) {
            $totals[] = $this->total('Pending registrations', User::where('registration_status', RegistrationStatus::Pending)->count(), 'core.users.index', ['status' => 'pending']);
        }

        if ($user->can('approvals.view')) {
            if ($user->can('approvals.decide')) {
                $totals[] = $this->total('Waiting for my decision', $this->approvals->waitingFor($user)->count(), 'core.approvals.index');
            }

            $totals[] = $this->total('My open requests', ApprovalRequest::where('requested_by', $user->id)
                ->where('status', ApprovalStatus::Pending)->count(), 'core.approvals.index');
        }

        $seesLogs = $user->can('audit_logs.view');

        return [
            'totals' => $totals,
            'activity' => $seesLogs ? AuditLog::with('user')->latest('id')->limit(5)->get() : null,
            'failedLogins' => $seesLogs ? LoginHistory::where('status', '!=', LoginStatus::Success)
                ->where('attempted_at', '>=', now()->subDays(7))->latest('id')->limit(5)->get() : null,
        ];
    }

    private function total(string $label, int $count, string $route, array $filters = []): array
    {
        return ['label' => $label, 'count' => $count, 'url' => route($route, $filters)];
    }
}

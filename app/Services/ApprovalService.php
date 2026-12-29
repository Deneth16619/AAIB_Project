<?php

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStep;
use App\Models\AuditLog;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Approvals for every module.
 *
 *     $approval = $approvals->submit($user, 'Buy 5 laptops', ['office-manager', 'administrator'], $order, $order->office);
 *
 * Steps are decided in order. Each step is a role slug (someone with that role in the
 * request's office) or one User. To react to the result, listen in a service provider:
 *
 *     ApprovalRequest::updated(function (ApprovalRequest $approval) {
 *         if ($approval->wasChanged('status') && $approval->approvable_type === (new Order)->getMorphClass()) { ... }
 *     });
 *
 * The listener runs in the same transaction, so an exception there undoes the decision.
 */
class ApprovalService
{
    /** @param  array<string|User>  $steps */
    public function submit(User $requester, string $title, array $steps, ?Model $subject = null, ?Office $office = null, ?string $reason = null): ApprovalRequest
    {
        if ($steps === []) {
            throw new InvalidArgumentException('An approval request needs at least one step.');
        }

        $approvers = array_map(fn (string|User $step) => $this->approver($step, $requester), array_values($steps));

        return DB::transaction(function () use ($requester, $title, $approvers, $subject, $office, $reason) {
            if ($subject) {
                // The lock stops two people from sending the same record at the same time.
                $subject->newQueryWithoutScopes()->whereKey($subject->getKey())->lockForUpdate()->first();
                $this->refuseIf(
                    ApprovalRequest::whereMorphedTo('approvable', $subject)->where('status', ApprovalStatus::Pending)->exists(),
                    'This record is already waiting for approval.',
                );
            }

            $request = ApprovalRequest::create([
                'approvable_type' => $subject?->getMorphClass(),
                'approvable_id' => $subject?->getKey(),
                'requested_by' => $requester->id,
                'office_id' => $office->id ?? $requester->office_id,
                'title' => $title,
                'reason' => $reason,
                'status' => ApprovalStatus::Pending,
                'current_step' => 1,
            ]);

            foreach ($approvers as $index => $approver) {
                $request->steps()->create($approver + ['step_order' => $index + 1, 'status' => ApprovalStatus::Pending]);
            }

            AuditLog::record('approval.submitted', $request, null, ['title' => $title, 'steps' => count($approvers)]);

            return $request;
        });
    }

    /** Pass $step (the step number the user saw) so a double click cannot approve the next step too. */
    public function approve(ApprovalRequest $request, User $user, ?string $comment = null, ?int $step = null): ApprovalRequest
    {
        return $this->decide($request, $user, $step, function (ApprovalRequest $request, ApprovalStep $current) use ($user, $comment) {
            $this->closeStep($current, ApprovalStatus::Approved, $user, $comment);
            $next = $request->steps()->where('step_order', '>', $current->step_order)->first();
            $request->update($next
                ? ['current_step' => $next->step_order]
                : ['status' => ApprovalStatus::Approved, 'completed_at' => now()]);
            AuditLog::record('approval.approved', $request, null, ['step' => $current->step_order, 'comment' => $comment]);
        });
    }

    public function reject(ApprovalRequest $request, User $user, string $comment, ?int $step = null): ApprovalRequest
    {
        $this->refuseIf(trim($comment) === '', 'Write a comment that explains the rejection.', 'comment');

        return $this->decide($request, $user, $step, function (ApprovalRequest $request, ApprovalStep $current) use ($user, $comment) {
            $this->closeStep($current, ApprovalStatus::Rejected, $user, $comment);
            $this->finish($request, ApprovalStatus::Rejected);
            AuditLog::record('approval.rejected', $request, null, ['step' => $current->step_order, 'comment' => $comment]);
        });
    }

    /** Only the person who sent the request can cancel it. */
    public function cancel(ApprovalRequest $request, User $user): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $user) {
            $request = $this->lockPending($request);

            if ($request->requested_by !== $user->id) {
                throw new AuthorizationException('Only the requester can cancel this request.');
            }

            $this->finish($request, ApprovalStatus::Cancelled);
            AuditLog::record('approval.cancelled', $request);

            return $request;
        });
    }

    /** Pending requests whose current step this user may decide. Never includes their own requests. */
    public function waitingFor(User $user): Builder
    {
        $query = ApprovalRequest::query();

        if (! $user->is_active || ! $user->can('approvals.decide')) {
            return $query->whereKey([]);
        }

        return $query->where('approval_requests.status', ApprovalStatus::Pending)
            ->where('requested_by', '!=', $user->id)
            ->whereHas('steps', fn (Builder $steps) => $steps
                ->whereColumn('approval_steps.step_order', 'approval_requests.current_step')
                ->where('approval_steps.status', ApprovalStatus::Pending)
                ->when(! $user->can('approvals.decide_any'), fn (Builder $steps) => $steps->where(fn (Builder $steps) => $steps
                    ->where('approver_id', $user->id)
                    ->orWhere(fn (Builder $steps) => $this->matchRole($steps, $user)))));
    }

    public function canDecide(ApprovalRequest $request, User $user): bool
    {
        return $this->waitingFor($user)->whereKey($request->id)->exists();
    }

    /** Requests this user may read: their own, those they decide or decided, and those for their role. */
    public function visibleTo(User $user): Builder
    {
        $decides = $user->can('approvals.decide');

        return ApprovalRequest::query()->when(! $user->can('approvals.decide_any'), fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query
                ->where('requested_by', $user->id)
                ->orWhereHas('steps', fn (Builder $steps) => $steps
                    ->where('decided_by', $user->id)
                    ->orWhere('approver_id', $user->id)
                    ->when($decides, fn (Builder $steps) => $steps->orWhere(fn (Builder $steps) => $this->matchRole($steps, $user))))));
    }

    /** Steps for a role of the user, in the user's office or without an office. */
    private function matchRole(Builder $steps, User $user): Builder
    {
        return $steps->whereIn('role_id', $user->roles->modelKeys())
            ->where(fn (Builder $steps) => $steps
                ->whereNull('approval_requests.office_id')
                ->orWhere('approval_requests.office_id', $user->office_id));
    }

    private function decide(ApprovalRequest $request, User $user, ?int $step, callable $change): ApprovalRequest
    {
        return DB::transaction(function () use ($request, $user, $step, $change) {
            $request = $this->lockPending($request);
            $this->refuseIf($step !== null && $step !== $request->current_step, 'This step is already decided.');

            if (! $this->canDecide($request, $user)) {
                throw new AuthorizationException('You cannot decide this request.');
            }

            $change($request, $request->steps()->where('step_order', $request->current_step)->sole());

            return $request;
        });
    }

    private function lockPending(ApprovalRequest $request): ApprovalRequest
    {
        $request = ApprovalRequest::whereKey($request->id)->lockForUpdate()->sole();
        $this->refuseIf($request->status !== ApprovalStatus::Pending, 'This request is already closed.');

        return $request;
    }

    private function closeStep(ApprovalStep $step, ApprovalStatus $status, User $user, ?string $comment): void
    {
        $step->update(['status' => $status, 'decided_by' => $user->id, 'decided_at' => now(), 'comment' => $comment]);
    }

    /** Steps first, then the request: listeners on the request read the final steps. */
    private function finish(ApprovalRequest $request, ApprovalStatus $status): void
    {
        $request->steps()->where('status', ApprovalStatus::Pending)->update(['status' => ApprovalStatus::Cancelled]);
        $request->update(['status' => $status, 'completed_at' => now()]);
    }

    /** Checked when the request is sent, so it cannot get stuck on a step that nobody may decide. */
    private function approver(string|User $step, User $requester): array
    {
        if ($step instanceof User) {
            $this->refuseIf($step->is($requester), 'You cannot approve your own request.');
            $this->refuseIf(! $step->is_active || ! $step->can('approvals.decide'), "{$step->name} cannot approve requests.");

            return ['approver_id' => $step->id];
        }

        $role = Role::with('permissions')->where('slug', $step)->first()
            ?? throw new InvalidArgumentException("There is no role \"$step\".");
        $this->refuseIf(! $role->permissions->contains('name', 'approvals.decide'), "The role {$role->name} cannot approve requests.");

        return ['role_id' => $role->id];
    }

    private function refuseIf(bool $refused, string $message, string $key = 'status'): void
    {
        if ($refused) {
            throw ValidationException::withMessages([$key => $message]);
        }
    }
}

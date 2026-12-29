<?php

namespace App\Http\Controllers\Core;

use App\Enums\ApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function __construct(private ApprovalService $approvals) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $status = $request->validate([
            'status' => ['nullable', Rule::in(['approved', 'rejected', 'cancelled'])],
        ])['status'] ?? null;
        $with = ['requester', 'office', 'steps.role', 'steps.approver'];

        return view('core.approvals.index', [
            'waiting' => $this->approvals->waitingFor($user)->with($with)
                ->oldest('id')->paginate(10, pageName: 'waiting')->withQueryString(),
            'mine' => ApprovalRequest::where('requested_by', $user->id)->with($with)
                ->latest('id')->paginate(10, pageName: 'mine')->withQueryString(),
            'history' => $this->approvals->visibleTo($user)->with($with)
                ->where('status', '!=', ApprovalStatus::Pending)
                ->when($status, fn ($query, $status) => $query->where('status', $status))
                ->latest('completed_at')->latest('id')->paginate(10, pageName: 'history')->withQueryString(),
            'status' => $status,
        ]);
    }

    public function show(Request $request, ApprovalRequest $approval): View
    {
        abort_unless($this->approvals->visibleTo($request->user())->whereKey($approval->id)->exists(), 403);

        return view('core.approvals.show', [
            'approval' => $approval->load(['requester', 'office', 'steps.role', 'steps.approver', 'steps.decider']),
            'canDecide' => $this->approvals->canDecide($approval, $request->user()),
            'canCancel' => $approval->status === ApprovalStatus::Pending && $approval->requested_by === $request->user()->id,
        ]);
    }

    public function approve(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $data = $this->decision($request, 'nullable');
        $this->approvals->approve($approval, $request->user(), $data['comment'] ?? null, (int) $data['step']);

        return to_route('core.approvals.index')->with('status', "Approved: {$approval->title}");
    }

    public function reject(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $data = $this->decision($request, 'required');
        $this->approvals->reject($approval, $request->user(), $data['comment'], (int) $data['step']);

        return to_route('core.approvals.index')->with('status', "Rejected: {$approval->title}");
    }

    public function cancel(Request $request, ApprovalRequest $approval): RedirectResponse
    {
        $this->approvals->cancel($approval, $request->user());

        return to_route('core.approvals.index')->with('status', "Cancelled: {$approval->title}");
    }

    private function decision(Request $request, string $comment): array
    {
        return $request->validate([
            'step' => ['required', 'integer'],
            'comment' => [$comment, 'string', 'max:1000'],
        ], ['comment.required' => 'Write a comment that explains the rejection.']);
    }
}

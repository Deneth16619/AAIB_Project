<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\HandlesItemLines;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Models\AuditLog;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockRequest;
use App\Models\Inventory\StockRequestStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class StockRequestController extends Controller
{
    use HandlesItemLines, LimitsToOffice;

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(StockRequestStatus::class)]])['status'] ?? null;

        return view('inventory.stock-requests.index', [
            'requests' => $this->visibleTo($request->user())
                ->with(['office', 'requester'])->withCount('lines')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
            'statuses' => collect(StockRequestStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]),
        ]);
    }

    public function create(Request $request): View
    {
        return view('inventory.stock-requests.create', [
            'office' => $request->user()->office,
            'items' => $this->activeItemOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $office = $request->user()->office;
        abort_unless($office?->is_active, 403, 'Your account is not linked to an active office.');
        $data = $this->validateWithLines($request, ['purpose' => ['required', 'string', 'max:255']]);

        $stockRequest = DB::transaction(function () use ($request, $office, $data) {
            $stockRequest = StockRequest::create([
                'office_id' => $office->id,
                'requested_by' => $request->user()->id,
                'purpose' => $data['purpose'],
            ]);
            $stockRequest->lines()->createMany($data['items']);
            AuditLog::record('stock_request.created', $stockRequest, null, $data);

            return $stockRequest;
        });

        return to_route('inventory.stock-requests.show', $stockRequest)
            ->with('status', "Request #{$stockRequest->id} sent for approval.");
    }

    public function show(Request $request, int $stockRequest): View
    {
        $stockRequest = $this->visibleTo($request->user())
            ->with(['office', 'requester', 'decider', 'issuer', 'lines.item'])->findOrFail($stockRequest);
        $user = $request->user();
        $inOffice = $this->officesFor($user)->contains($stockRequest->office_id);

        return view('inventory.stock-requests.show', [
            'stockRequest' => $stockRequest,
            'inStock' => OfficeStock::where('office_id', $stockRequest->office_id)->pluck('quantity', 'inventory_item_id'),
            'showStock' => $inOffice && ($user->can('stock_requests.approve') || $user->can('stock_requests.issue')),
            'canDecide' => $inOffice && $user->can('stock_requests.approve')
                && $stockRequest->status === StockRequestStatus::Pending && $stockRequest->requested_by !== $user->id,
            'canIssue' => $inOffice && $user->can('stock_requests.issue') && $stockRequest->status === StockRequestStatus::Approved,
        ]);
    }

    public function decide(Request $request, int $stockRequest): RedirectResponse
    {
        $stockRequest = $this->inOfficeOf($request->user())->findOrFail($stockRequest);
        abort_if($stockRequest->requested_by === $request->user()->id, 403, 'You cannot decide your own request.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'decision_note' => ['nullable', 'required_if:decision,reject', 'string', 'max:255'],
        ], ['decision_note.required_if' => 'Give a reason when you reject a request.']);

        $approve = $data['decision'] === 'approve';
        $stockRequest->decide($approve, $request->user(), $data['decision_note'] ?? null);

        return to_route('inventory.stock-requests.show', $stockRequest)
            ->with('status', "Request #{$stockRequest->id} ".($approve ? 'approved.' : 'rejected.'));
    }

    public function issue(Request $request, int $stockRequest): RedirectResponse
    {
        $stockRequest = $this->inOfficeOf($request->user())->findOrFail($stockRequest);
        $stockRequest->issue($request->user());

        return to_route('inventory.stock-requests.show', $stockRequest)
            ->with('status', "Request #{$stockRequest->id} issued. Stock is updated.");
    }

    /** Everyone sees their own requests. Managers and store keepers see their office's requests too. */
    private function visibleTo(User $user): Builder
    {
        if (! $user->can('stock_requests.approve') && ! $user->can('stock_requests.issue')) {
            return StockRequest::where('requested_by', $user->id);
        }

        return StockRequest::where(fn ($query) => $query->where('requested_by', $user->id)
            ->orWhereIn('office_id', $this->officesFor($user)->modelKeys()));
    }

    private function inOfficeOf(User $user): Builder
    {
        return StockRequest::whereIn('office_id', $this->officesFor($user)->modelKeys());
    }
}

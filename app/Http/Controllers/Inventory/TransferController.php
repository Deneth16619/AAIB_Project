<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\HandlesItemLines;
use App\Http\Controllers\Inventory\Concerns\LimitsToOffice;
use App\Models\AuditLog;
use App\Models\Inventory\StockTransfer;
use App\Models\Inventory\StockTransferStatus;
use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransferController extends Controller
{
    use HandlesItemLines, LimitsToOffice;

    public function index(Request $request): View
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(StockTransferStatus::class)]])['status'] ?? null;

        return view('inventory.transfers.index', [
            'transfers' => $this->visibleTo($request->user())
                ->with(['fromOffice', 'toOffice'])->withCount('lines')
                ->when($status, fn ($query) => $query->where('status', $status))
                ->latest('id')->paginate(20)->withQueryString(),
            'status' => $status,
            'statuses' => collect(StockTransferStatus::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]),
        ]);
    }

    public function create(Request $request): View
    {
        return view('inventory.transfers.create', [
            'fromOffices' => $this->officesFor($request->user())->where('is_active', true)->pluck('name', 'id'),
            'toOffices' => Office::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'fromOfficeId' => $request->user()->office_id,
            'items' => $this->activeItemOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $fromOffices = $this->officesFor($request->user())->where('is_active', true);
        $data = $this->validateWithLines($request, [
            'from_office_id' => ['required', 'integer', Rule::in($fromOffices->modelKeys())],
            'to_office_id' => ['required', 'integer', 'different:from_office_id', Rule::exists('offices', 'id')->where('is_active', true)],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['from_office_id' => 'sending office', 'to_office_id' => 'receiving office']);

        $transfer = DB::transaction(function () use ($request, $data) {
            $transfer = StockTransfer::create([
                'from_office_id' => $data['from_office_id'],
                'to_office_id' => $data['to_office_id'],
                'note' => $data['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $transfer->lines()->createMany($data['items']);
            AuditLog::record('stock_transfer.created', $transfer, null, $data);

            return $transfer;
        });

        return to_route('inventory.transfers.show', $transfer)
            ->with('status', "Transfer #{$transfer->id} created. Stock moves when you send it.");
    }

    public function show(Request $request, int $transfer): View
    {
        $transfer = $this->visibleTo($request->user())
            ->with(['fromOffice', 'toOffice', 'creator', 'sender', 'receiver', 'canceller', 'lines.item'])->findOrFail($transfer);
        $offices = $this->officesFor($request->user());
        $canManage = $request->user()->can('transfers.manage');

        return view('inventory.transfers.show', [
            'transfer' => $transfer,
            'canSend' => $canManage && $transfer->status === StockTransferStatus::Draft && $offices->contains($transfer->from_office_id),
            'canReceive' => $canManage && $transfer->status === StockTransferStatus::Sent && $offices->contains($transfer->to_office_id),
        ]);
    }

    public function send(Request $request, int $transfer): RedirectResponse
    {
        $transfer = $this->fromOfficeOf($request->user())->findOrFail($transfer);
        $transfer->send($request->user());

        return to_route('inventory.transfers.show', $transfer)
            ->with('status', "Transfer #{$transfer->id} sent. {$transfer->toOffice->name} must confirm receipt.");
    }

    public function receive(Request $request, int $transfer): RedirectResponse
    {
        $transfer = StockTransfer::whereIn('to_office_id', $this->officesFor($request->user())->modelKeys())->findOrFail($transfer);
        $transfer->receive($request->user());

        return to_route('inventory.transfers.show', $transfer)
            ->with('status', "Transfer #{$transfer->id} received. Stock is added to {$transfer->toOffice->name}.");
    }

    public function cancel(Request $request, int $transfer): RedirectResponse
    {
        $transfer = $this->fromOfficeOf($request->user())->findOrFail($transfer);
        $transfer->cancel($request->user());

        return to_route('inventory.transfers.show', $transfer)->with('status', "Transfer #{$transfer->id} cancelled.");
    }

    /** Transfers going out of or into the user's offices. */
    private function visibleTo(User $user): Builder
    {
        $offices = $this->officesFor($user)->modelKeys();

        return StockTransfer::where(fn ($query) => $query
            ->whereIn('from_office_id', $offices)->orWhereIn('to_office_id', $offices));
    }

    private function fromOfficeOf(User $user): Builder
    {
        return StockTransfer::whereIn('from_office_id', $this->officesFor($user)->modelKeys());
    }
}

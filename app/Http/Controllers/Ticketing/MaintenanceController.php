<?php

namespace App\Http\Controllers\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Contracts\Ticketing\StockService;
use App\Enums\Ticketing\MaintenanceStatus;
use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Models\Ticketing\Ticket;
use App\Services\Ticketing\MaintenanceService;
use App\Services\Ticketing\ReportService;
use App\Services\Ticketing\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MaintenanceController extends Controller
{
    public function __construct(
        private readonly MaintenanceService $maintenance,
        private readonly AssetRegister $assets,
        private readonly Staff $staff,
    ) {}

    public function index(Request $request, ReportService $reports): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['open', ...array_column(MaintenanceStatus::cases(), 'value')])],
        ]);
        $user = $request->user();
        $records = MaintenanceRecord::visibleTo($user)
            ->when($filters['q'] ?? null, function ($q, $term) {
                $like = "%$term%";
                $q->where(fn ($q) => $q->whereLike('record_no', $like)->orWhereLike('title', $like));
            })
            ->when($filters['status'] ?? null, fn ($q, $status) => $status === 'open' ? $q->open() : $q->where('status', $status))
            ->with('technician', 'office')->latest('id')->paginate(config('ticketing.per_page'))->withQueryString();
        $schedules = MaintenanceSchedule::visibleTo($user)->where('is_active', true)->with('technician')->orderBy('next_due_date')->limit(50)->get();

        return view('ticketing.maintenance.index', [
            'filters' => $filters,
            'records' => $records,
            'assets' => $this->assets->findMany($records->pluck('asset_id')->all()),
            'summary' => $reports->maintenanceSummary($user),
            'overdue' => $schedules->filter->isOverdue(),
            'upcoming' => $schedules->filter->isUpcoming(),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', MaintenanceRecord::class);
        $ticket = $request->integer('ticket') ? Ticket::findOrFail($request->integer('ticket')) : null;
        if ($ticket) {
            Gate::authorize('handle', $ticket);
        }
        $user = $request->user();

        return view('ticketing.maintenance.create', [
            'ticket' => $ticket,
            'asset' => $ticket?->asset_id ? $this->assets->find($ticket->asset_id) : null,
            'assetsConnected' => $this->assets->isConnected(),
            'technicians' => $user->can('maintenance.assign') ? $this->staff->technicians() : $this->staff->technicians()->where('id', $user->id),
            'offices' => $user->can('maintenance.view_all') ? Office::where('is_active', true)->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $record = $this->maintenance->create($request->user(), $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'ticket_id' => ['nullable', 'integer', 'exists:tickets,id'],
            'asset_id' => ['nullable', 'integer'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'technician_id' => ['nullable', 'integer'],
            'scheduled_date' => ['nullable', 'date_format:Y-m-d'],
        ]));

        return $this->done($record, "Maintenance {$record->record_no} has been created.");
    }

    public function show(Request $request, MaintenanceRecord $record, StockService $stock): View
    {
        Gate::authorize('view', $record);
        $record->load('ticket', 'schedule', 'office', 'requester', 'technician', 'parts.requester');

        return view('ticketing.maintenance.show', [
            'record' => $record,
            'logs' => $record->logs()->with('user')->latest('id')->get(),
            'asset' => $record->asset_id ? $this->assets->find($record->asset_id) : null,
            'canIssue' => $stock->canTransact(),
            'technicians' => $request->user()->can('assign', $record) ? $this->staff->technicians() : collect(),
        ]);
    }

    public function assign(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $data = $request->validate(['technician_id' => ['required', 'integer']]);
        $this->maintenance->assign($request->user(), $record, (int) $data['technician_id']);

        return $this->done($record, 'The technician has been assigned.');
    }

    public function start(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $this->maintenance->start($request->user(), $record);

        return $this->done($record, 'Work has started.');
    }

    public function entry(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $data = $request->validate([
            'entry_type' => ['required', Rule::in(['inspection', 'repair', 'cost'])],
            'body' => ['required', 'string', 'max:5000'],
            'cost_type' => ['exclude_unless:entry_type,cost', 'required', Rule::in(['labour', 'other'])],
            'amount' => ['exclude_unless:entry_type,cost', 'required', 'decimal:0,2', 'gt:0', 'max:99999999'],
        ]);
        $this->maintenance->addEntry($request->user(), $record, $data['entry_type'], $data['body'], $data['cost_type'] ?? null, (float) ($data['amount'] ?? 0));

        return $this->done($record, 'The entry has been added.');
    }

    public function complete(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $data = $request->validate([
            'outcome' => ['required', 'string', 'max:5000'],
            'condition_after' => ['nullable', Rule::in(config('ticketing.asset_conditions'))],
        ]);
        $this->maintenance->complete($request->user(), $record, $data['outcome'], $data['condition_after'] ?? null);

        return $this->done($record, 'The work is completed.');
    }

    public function cancel(Request $request, MaintenanceRecord $record): RedirectResponse
    {
        Gate::authorize('view', $record);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->maintenance->cancel($request->user(), $record, $data['reason']);

        return $this->done($record, 'The work has been cancelled.');
    }

    private function done(MaintenanceRecord $record, string $message): RedirectResponse
    {
        return redirect()->route('ticketing.maintenance.show', $record)->with('status', $message);
    }
}

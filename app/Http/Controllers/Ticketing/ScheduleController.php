<?php

namespace App\Http\Controllers\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Enums\Ticketing\Frequency;
use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Services\Ticketing\ScheduleService;
use App\Services\Ticketing\Staff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedules, private readonly AssetRegister $assets) {}

    public function index(Request $request): View
    {
        $schedules = MaintenanceSchedule::visibleTo($request->user())->with('technician', 'office')
            ->orderByDesc('is_active')->orderBy('next_due_date')->paginate(config('ticketing.per_page'));

        return view('ticketing.schedules.index', [
            'schedules' => $schedules,
            'assets' => $this->assets->findMany($schedules->pluck('asset_id')->all()),
        ]);
    }

    public function create(Request $request, Staff $staff): View
    {
        Gate::authorize('create', MaintenanceSchedule::class);

        return $this->form($request, $staff, new MaintenanceSchedule(['frequency' => 'monthly', 'interval_count' => 1, 'lead_days' => 3, 'start_date' => today()]));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', MaintenanceSchedule::class);
        $this->schedules->save($request->user(), $this->validated($request));

        return redirect()->route('ticketing.schedules.index')->with('status', 'The schedule has been created.');
    }

    public function edit(Request $request, MaintenanceSchedule $schedule, Staff $staff): View
    {
        Gate::authorize('update', $schedule);

        return $this->form($request, $staff, $schedule);
    }

    public function update(Request $request, MaintenanceSchedule $schedule): RedirectResponse
    {
        Gate::authorize('update', $schedule);
        $this->schedules->save($request->user(), $this->validated($request), $schedule);

        return redirect()->route('ticketing.schedules.index')->with('status', 'The schedule has been saved.');
    }

    public function toggle(Request $request, MaintenanceSchedule $schedule): RedirectResponse
    {
        $schedule = $this->schedules->toggle($request->user(), $schedule);

        return redirect()->route('ticketing.schedules.index')->with('status', $schedule->is_active ? 'The schedule is active again.' : 'The schedule is paused.');
    }

    public function start(Request $request, MaintenanceSchedule $schedule): RedirectResponse
    {
        return redirect()->route('ticketing.maintenance.show', $this->schedules->start($request->user(), $schedule));
    }

    private function form(Request $request, Staff $staff, MaintenanceSchedule $schedule): View
    {
        return view('ticketing.schedules.form', [
            'schedule' => $schedule,
            'asset' => $schedule->asset_id ? $this->assets->find($schedule->asset_id) : null,
            'assetsConnected' => $this->assets->isConnected(),
            'technicians' => $staff->technicians(),
            'offices' => $request->user()->can('maintenance.view_all') ? Office::where('is_active', true)->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'instructions' => ['nullable', 'string', 'max:5000'],
            'asset_id' => ['nullable', 'integer'],
            'office_id' => ['nullable', 'integer', 'exists:offices,id'],
            'technician_id' => ['nullable', 'integer'],
            'frequency' => ['required', Rule::enum(Frequency::class)],
            'interval_count' => ['required', 'integer', 'between:1,365'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'lead_days' => ['required', 'integer', 'between:0,90'],
        ]);
    }
}

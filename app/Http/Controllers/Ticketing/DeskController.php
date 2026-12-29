<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Models\Ticketing\Ticket;
use App\Services\Ticketing\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DeskController extends Controller
{
    public function index(Request $request, ReportService $reports): View
    {
        $user = $request->user();

        return view('ticketing.dashboard', [
            'summary' => $reports->summary($user),
            'trend' => $reports->trend($user),
            'categories' => $reports->byCategory($user)->take(8),
            // Overdue first, then by target time.
            'attention' => Ticket::visibleTo($user)->unfinished()->with('category', 'officer', 'assignedDepartment', 'requester')
                ->orderBy('due_at')->limit(8)->get(),
            'schedules' => $user->can('maintenance.view')
                ? MaintenanceSchedule::visibleTo($user)->where('is_active', true)->with('technician')->orderBy('next_due_date')->limit(5)->get()
                : null,
        ]);
    }
}

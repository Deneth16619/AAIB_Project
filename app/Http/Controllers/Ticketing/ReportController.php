<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\Office;
use App\Models\Ticketing\TicketCategory;
use App\Services\Ticketing\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $filters = $this->filters($request);

        return view('ticketing.reports.index', [
            'filters' => $filters,
            'summary' => $this->reports->summary($user, $filters),
            'categories' => $this->reports->byCategory($user, $filters),
            'offices' => $this->reports->byOffice($user, $filters),
            'officers' => $this->reports->byOfficer($user, $filters),
            'maintenance' => $this->reports->maintenanceSummary($user, $filters),
            'completed' => $this->reports->completedMaintenance($user, $filters, 20),
            'parts' => $this->reports->partsUsed($user, $filters),
            'officeNames' => Office::orderBy('name')->pluck('name', 'id'),
            'categoryNames' => TicketCategory::ordered()->pluck('name', 'id'),
        ]);
    }

    public function export(Request $request, string $report): StreamedResponse
    {
        $rows = $this->reports->export($report, $request->user(), $this->filters($request));

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read Sinhala and Tamil names
            if ($rows->isNotEmpty()) {
                fputcsv($out, array_map(Str::headline(...), array_keys($rows->first())), escape: '');
            }
            foreach ($rows as $row) {
                fputcsv($out, array_map($this->safeCell(...), $row), escape: '');
            }
            fclose($out);
        }, "$report-".today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Text starting with one of these would run as a formula in a spreadsheet. */
    private function safeCell(mixed $value): mixed
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'$value" : $value;
    }

    private function filters(Request $request): array
    {
        return $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'office_id' => ['nullable', 'integer'],
            'category_id' => ['nullable', 'integer'],
        ]);
    }
}

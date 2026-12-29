<?php

namespace App\Services\Ticketing;

use App\Contracts\Ticketing\AssetRegister;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Figures for dashboards and reports, always limited to what the user may see.
 * Total = open + resolved + rejected. Open is every unfinished ticket; pending and overdue are part of it.
 * Resolved includes closed. Filters: from, to (by creation date), office_id, category_id.
 */
class ReportService
{
    public const REPORTS = [
        'categories' => 'Tickets by category',
        'offices' => 'Tickets by office',
        'officers' => 'Officer performance',
        'maintenance' => 'Completed maintenance',
        'parts' => 'Spare parts used',
    ];

    public function __construct(private readonly AssetRegister $assets) {}

    public function summary(User $user, array $filters = []): array
    {
        return $this->numbers($this->tickets($user, $filters)->toBase()->selectRaw($this->counts(), $this->bindings())->first());
    }

    public function byCategory(User $user, array $filters = []): Collection
    {
        return $this->grouped($user, $filters, 'ticket_categories', 'category_id');
    }

    public function byOffice(User $user, array $filters = []): Collection
    {
        return $this->grouped($user, $filters, 'offices', 'office_id');
    }

    public function byOfficer(User $user, array $filters = []): Collection
    {
        return $this->grouped($user, $filters, 'users', 'assigned_to', rating: true)->reject(fn ($row) => $row['label'] === 'Not set')->values();
    }

    /** Tickets created and resolved on each of the last days, today included. */
    public function trend(User $user, int $days = 14): array
    {
        $start = today()->subDays($days - 1);
        $trend = collect(range(0, $days - 1))->mapWithKeys(fn (int $i) => [$start->copy()->addDays($i)->toDateString() => ['created' => 0, 'resolved' => 0]])->all();

        foreach (['created' => 'created_at', 'resolved' => 'resolved_at'] as $key => $column) {
            $rows = $this->tickets($user, [])->toBase()->where("tickets.$column", '>=', $start)
                ->selectRaw("DATE(tickets.$column) as day, COUNT(*) as n")->groupBy('day')->pluck('n', 'day');
            foreach ($rows as $day => $count) {
                if (isset($trend[$day])) {
                    $trend[$day][$key] = (int) $count;
                }
            }
        }

        return $trend;
    }

    public function maintenanceSummary(User $user, array $filters = []): array
    {
        $row = (array) $this->records($user, $filters)->toBase()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN maintenance_records.status IN ('requested', 'assigned', 'in_progress') THEN 1 ELSE 0 END) as open,
            SUM(CASE WHEN maintenance_records.status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN maintenance_records.type = 'preventive' THEN 1 ELSE 0 END) as preventive,
            SUM(labour_cost) as labour, SUM(parts_cost) as parts, SUM(other_cost) as other
        ")->first();
        $row = array_map(floatval(...), $row);

        return $row + ['cost' => $row['labour'] + $row['parts'] + $row['other']];
    }

    public function completedMaintenance(User $user, array $filters = [], ?int $limit = null): Collection
    {
        $records = $this->records($user, $filters)->where('status', 'completed')->with('technician', 'office')
            ->latest('completed_at')->latest('id')->when($limit, fn ($q) => $q->limit($limit))->get();
        $assets = $this->assets->findMany($records->pluck('asset_id')->all());

        return $records->map(fn (MaintenanceRecord $r) => [
            'id' => $r->id,
            'record_no' => $r->record_no,
            'title' => $r->title,
            'type' => ucfirst($r->type),
            'asset' => $r->asset_id ? ($assets[$r->asset_id] ?? null)?->label() ?? "#{$r->asset_id}" : '',
            'office' => $r->office?->name ?? '',
            'technician' => $r->technician?->name ?? '',
            'completed' => $r->completed_at->format('Y-m-d'),
            'condition' => $r->condition_after ?? '',
            'cost' => $r->totalCost(),
        ]);
    }

    public function partsUsed(User $user, array $filters = []): Collection
    {
        return $this->records($user, $filters)->toBase()
            ->join('maintenance_parts', 'maintenance_parts.record_id', '=', 'maintenance_records.id')
            ->where('maintenance_parts.status', 'issued')
            ->groupBy('maintenance_parts.inventory_item_id')
            ->selectRaw('MAX(maintenance_parts.item_name) as label, SUM(maintenance_parts.quantity) as quantity, SUM(maintenance_parts.quantity * maintenance_parts.unit_cost) as cost')
            ->orderByDesc('cost')->get()
            ->map(fn ($r) => ['label' => $r->label, 'quantity' => (int) $r->quantity, 'cost' => (float) $r->cost]);
    }

    /** Rows of one of the REPORTS, for the CSV export. */
    public function export(string $report, User $user, array $filters): Collection
    {
        return match ($report) {
            'categories' => $this->byCategory($user, $filters),
            'offices' => $this->byOffice($user, $filters),
            'officers' => $this->byOfficer($user, $filters),
            'maintenance' => $this->completedMaintenance($user, $filters)->map(fn ($row) => collect($row)->except('id')->all()),
            'parts' => $this->partsUsed($user, $filters),
        };
    }

    private function grouped(User $user, array $filters, string $table, string $key, bool $rating = false): Collection
    {
        return $this->tickets($user, $filters)->toBase()
            ->leftJoin($table, "$table.id", '=', "tickets.$key")
            ->when($rating, fn ($q) => $q->leftJoin('ticket_feedback', 'ticket_feedback.ticket_id', '=', 'tickets.id'))
            ->groupBy("tickets.$key", "$table.name")
            ->selectRaw("$table.name as label, ".($rating ? 'AVG(ticket_feedback.rating) as rating, ' : '').$this->counts(), $this->bindings())
            ->orderByDesc('total')->orderBy('label')->get()
            ->map(fn ($row) => ['label' => $row->label ?? 'Not set'] + $this->numbers($row)
                + ($rating ? ['rating' => $row->rating === null ? null : round((float) $row->rating, 1)] : []));
    }

    private function tickets(User $user, array $filters): Builder
    {
        return $this->filter(Ticket::visibleTo($user), 'tickets', $filters)
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('tickets.category_id', $id));
    }

    private function records(User $user, array $filters): Builder
    {
        return $this->filter(MaintenanceRecord::visibleTo($user), 'maintenance_records', $filters);
    }

    private function filter(Builder $query, string $table, array $filters): Builder
    {
        return $query
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where("$table.created_at", '>=', "$date 00:00:00"))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where("$table.created_at", '<=', "$date 23:59:59"))
            ->when($filters['office_id'] ?? null, fn ($q, $id) => $q->where("$table.office_id", $id));
    }

    /** Needs bindings(). */
    private function counts(): string
    {
        $open = "tickets.status NOT IN ('resolved', 'closed', 'rejected')";
        $count = fn (string $when, string $as) => "SUM(CASE WHEN $when THEN 1 ELSE 0 END) as $as";
        $hours = DB::getDriverName() === 'sqlite'
            ? '(julianday(tickets.resolved_at) - julianday(tickets.created_at)) * 24'
            : 'TIMESTAMPDIFF(MINUTE, tickets.created_at, tickets.resolved_at) / 60';

        return implode(', ', [
            'COUNT(*) as total',
            $count($open, 'open_count'),
            $count("tickets.status = 'pending'", 'pending'),
            $count("$open AND tickets.due_at < ?", 'overdue'),
            $count("$open AND tickets.priority = 'critical'", 'critical'),
            $count("$open AND tickets.assigned_to IS NULL", 'unassigned'),
            $count("tickets.status IN ('resolved', 'closed')", 'resolved'),
            $count("tickets.status = 'rejected'", 'rejected'),
            "AVG($hours) as hours",
        ]);
    }

    private function bindings(): array
    {
        return [now()->toDateTimeString()];
    }

    private function numbers(object $row): array
    {
        return [
            'total' => (int) $row->total,
            'open' => (int) $row->open_count,
            'pending' => (int) $row->pending,
            'overdue' => (int) $row->overdue,
            'critical' => (int) $row->critical,
            'unassigned' => (int) $row->unassigned,
            'resolved' => (int) $row->resolved,
            'rejected' => (int) $row->rejected,
            'hours' => $row->hours === null ? null : round((float) $row->hours, 1),
        ];
    }
}

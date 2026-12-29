<?php

namespace Tests\Feature\Ticketing;

use App\Enums\Ticketing\Frequency;
use App\Models\Ticketing\MaintenanceRecord;
use App\Models\Ticketing\MaintenanceSchedule;
use App\Services\Ticketing\ReportService;
use Carbon\CarbonImmutable;
use Database\Seeders\TicketingDemoSeeder;
use PHPUnit\Framework\Attributes\DataProvider;

class ScheduleAndReportTest extends TicketingTestCase
{
    private function schedule(array $changes = []): MaintenanceSchedule
    {
        $this->actingAs($this->manager)->post('/ticketing/schedules', $changes + [
            'title' => 'Server check', 'frequency' => 'weekly', 'interval_count' => 1, 'lead_days' => 3,
            'start_date' => today()->toDateString(), 'technician_id' => $this->officer->id,
        ])->assertSessionHasNoErrors();

        return MaintenanceSchedule::latest('id')->first();
    }

    public static function dates(): array
    {
        return [
            'not started' => ['daily', 1, '2026-05-10', '2026-05-01', '2026-05-10'],
            'daily' => ['daily', 3, '2026-05-01', '2026-05-04', '2026-05-07'],
            'weekly, late' => ['weekly', 2, '2026-05-01', '2026-05-20', '2026-05-29'],
            'month end in February' => ['monthly', 1, '2026-01-31', '2026-01-31', '2026-02-28'],
            'back to the 31st' => ['monthly', 1, '2026-01-31', '2026-02-28', '2026-03-31'],
            'leap day' => ['yearly', 1, '2028-02-29', '2028-02-29', '2029-02-28'],
        ];
    }

    #[DataProvider('dates')]
    public function test_next_date(string $frequency, int $interval, string $start, string $after, string $expected): void
    {
        $next = Frequency::from($frequency)->nextAfter(CarbonImmutable::parse($start), $interval, CarbonImmutable::parse($after));
        $this->assertSame($expected, $next->toDateString());
    }

    public function test_completing_scheduled_work_sets_the_next_date(): void
    {
        $schedule = $this->schedule();
        $this->actingAs($this->officer)->post("/ticketing/schedules/{$schedule->id}/start")->assertRedirect();
        $this->post("/ticketing/schedules/{$schedule->id}/start")->assertRedirect(); // opens the same record
        $record = MaintenanceRecord::sole();
        $this->assertSame('preventive', $record->type);

        $this->post("/ticketing/maintenance/{$record->id}/start")->assertSessionHasNoErrors();
        $this->post("/ticketing/maintenance/{$record->id}/entries", ['entry_type' => 'inspection', 'body' => 'All fine'])->assertSessionHasNoErrors();
        $this->post("/ticketing/maintenance/{$record->id}/complete", ['outcome' => 'All fine'])->assertSessionHasNoErrors();

        $schedule->refresh();
        $this->assertSame(today()->toDateString(), $schedule->last_completed_date->toDateString());
        $this->assertSame(today()->addWeek()->toDateString(), $schedule->next_due_date->toDateString());
    }

    public function test_alerts_are_sent_once_per_due_date_and_not_while_paused(): void
    {
        $this->schedule(['title' => 'Soon', 'start_date' => today()->addDays(2)->toDateString()]);
        $this->schedule(['title' => 'Late', 'start_date' => today()->subDay()->toDateString()]);
        $this->schedule(['title' => 'Far', 'start_date' => today()->addDays(30)->toDateString()]);
        $paused = $this->schedule(['title' => 'Paused', 'start_date' => today()->subDay()->toDateString()]);
        $this->post("/ticketing/schedules/{$paused->id}/toggle")->assertSessionHasNoErrors();

        $this->artisan('ticketing:run')->assertSuccessful();
        $this->artisan('ticketing:run')->assertSuccessful();

        foreach ([$this->officer, $this->manager] as $user) {
            $this->assertEqualsCanonicalizing(['Upcoming maintenance: Soon', 'Overdue maintenance: Late'], $this->titles($user));
        }
    }

    public function test_only_managers_of_the_office_change_schedules(): void
    {
        $schedule = $this->schedule();
        $data = ['title' => 'Changed', 'frequency' => 'monthly', 'interval_count' => 1, 'lead_days' => 1, 'start_date' => '2030-01-31'];
        foreach ([$this->officer, $this->person('office-manager', $this->otherOffice)] as $user) {
            $this->actingAs($user)->put("/ticketing/schedules/{$schedule->id}", $data)->assertForbidden();
            $this->post("/ticketing/schedules/{$schedule->id}/toggle")->assertForbidden();
        }
        $this->actingAs($this->manager)->get("/ticketing/schedules/{$schedule->id}/edit")->assertOk();
        $this->put("/ticketing/schedules/{$schedule->id}", $data)->assertSessionHasNoErrors();
        $this->assertSame('2030-01-31', $schedule->refresh()->next_due_date->toDateString());
    }

    public function test_report_figures_and_scope(): void
    {
        $resolved = $this->assignedTicket();
        $this->move($this->officer, $resolved, 'in_progress');
        $this->move($this->officer, $resolved, 'resolved', 'Done');
        $resolved->refresh()->forceFill(['created_at' => $resolved->resolved_at->copy()->subHours(6)])->save();
        $this->step($this->employee, $resolved, 'feedback', ['rating' => 4]);
        $late = $this->assignedTicket(['priority' => 'critical']);
        $late->update(['due_at' => now()->subHour()]);
        $this->ticket($this->person('employee', $this->otherOffice));

        $reports = app(ReportService::class);
        $summary = $reports->summary($this->manager);
        $this->assertSame([2, 1, 1, 1, 1, 0], [$summary['total'], $summary['open'], $summary['overdue'], $summary['critical'], $summary['resolved'], $summary['unassigned']]);
        $this->assertSame(6.0, $summary['hours']);
        $this->assertSame(3, $reports->summary($this->admin())['total']);
        $this->assertSame(0, $reports->summary($this->admin(), ['to' => '2020-01-01'])['total']);

        $officer = $reports->byOfficer($this->manager)->sole();
        $this->assertSame([$this->officer->name, 2, 4.0], [$officer['label'], $officer['total'], $officer['rating']]);
        $this->assertCount(2, $reports->byOffice($this->admin()));
        $this->assertSame(2, $reports->byCategory($this->manager)->sole()['total']);
        $this->assertSame(1, array_sum(array_column($reports->trend($this->manager), 'resolved')));

        foreach (['/ticketing/desk', '/ticketing/reports', '/ticketing/reports?office_id='.$this->office->id] as $page) {
            $this->actingAs($this->manager)->get($page)->assertOk();
        }
        $this->actingAs($this->employee)->get('/ticketing/reports')->assertForbidden();
    }

    public function test_csv_export_neutralises_formulas(): void
    {
        $this->officer->update(['name' => '=HYPERLINK("http://x")']);
        $this->assignedTicket();

        $csv = $this->actingAs($this->manager)->get('/ticketing/reports/export/officers')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        foreach (array_keys(ReportService::REPORTS) as $report) {
            $this->get("/ticketing/reports/export/$report")->assertOk();
        }
        $this->get('/ticketing/reports/export/users')->assertNotFound();
    }

    public function test_demo_data_can_be_added_twice(): void
    {
        $this->seed(TicketingDemoSeeder::class);
        $this->seed(TicketingDemoSeeder::class);
        $this->assertDatabaseCount('tickets', 5);
    }
}

<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\ItemCategory;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransactionType;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/inventory/reports';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->loginAs('manager');
    }

    private function loginAs(string $name): void
    {
        $this->actingAs(User::where('email', "$name@aaib.test")->sole());
    }

    /** The CSV as rows of cells, without the header. */
    private function csv(string $query): array
    {
        $content = $this->get(self::URL."/export?$query")->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = array_filter(explode("\n", substr($content, 3)));

        return array_slice(array_map(fn ($line) => str_getcsv($line, escape: ''), array_values($lines)), 1);
    }

    public function test_every_report_opens_and_its_csv_matches_the_page(): void
    {
        $expected = [
            'stock' => 'PAP-A4', 'low-stock' => 'TON-BLK', 'movements' => 'Opening stock',
            'transfers' => 'Kandy Branch', 'assets' => 'LAP-002', 'assigned-assets' => 'LAP-001',
        ];

        foreach ($expected as $report => $text) {
            $rows = $this->csv("report=$report");
            $this->assertNotEmpty($rows);
            $this->assertStringContainsString($text, json_encode($rows));
            $this->get(self::URL."?report=$report")->assertOk()->assertSee($text)->assertSee(': '.count($rows).' row');
        }
    }

    public function test_low_stock_and_assigned_reports_leave_out_the_rest(): void
    {
        $this->assertEqualsCanonicalizing(['PAP-A3', 'TON-BLK'], array_column($this->csv('report=low-stock'), 1));
        $this->assertSame(['LAP-001'], array_column($this->csv('report=assigned-assets'), 0));
    }

    public function test_reports_show_only_the_users_offices(): void
    {
        $kandy = Office::where('code', 'KDY')->sole();
        $this->assertSame(['Head Office'], array_values(array_unique(array_column($this->csv('report=stock'), 0))));
        $this->get(self::URL."?office={$kandy->id}")->assertSessionHasErrors('office');
        $this->get(self::URL."/export?office={$kandy->id}")->assertSessionHasErrors('office');

        $this->loginAs('admin');
        $this->assertSame(['Kandy Branch'], array_values(array_unique(array_column($this->csv("report=stock&office={$kandy->id}"), 0))));
        $this->assertCount(2, array_unique(array_column($this->csv('report=stock'), 0)));
    }

    public function test_category_and_date_filters(): void
    {
        $stationery = ItemCategory::where('name', 'Stationery')->sole()->id;
        $this->assertEqualsCanonicalizing(['PAP-A4', 'PAP-A3', 'PEN-BLU'], array_column($this->csv("report=stock&category=$stationery"), 1));

        $today = now()->format('Y-m-d');
        $tomorrow = now()->addDay()->format('Y-m-d');

        foreach (['movements', 'transfers', 'assigned-assets'] as $report) {
            $this->assertNotEmpty($this->csv("report=$report&from=$today&to=$today"));
            $this->assertEmpty($this->csv("report=$report&from=$tomorrow"));
        }

        $this->assertNotEmpty($this->csv('report=assets&from=2026-03-10&to=2026-03-10'));
        $this->assertEmpty($this->csv('report=assets&to=2026-03-09'));
        $this->get(self::URL."?from=$tomorrow&to=$today")->assertSessionHasErrors('to');
        $this->get(self::URL.'?report=secrets')->assertSessionHasErrors('report');
    }

    public function test_csv_text_cannot_run_as_a_formula(): void
    {
        $toner = InventoryItem::where('code', 'TON-BLK')->sole();
        OfficeStock::move(auth()->user()->office, $toner, StockTransactionType::Issue, -1, auth()->user(), '=HYPERLINK("http://bad")');
        $row = $this->csv('report=movements')[0];

        $this->assertSame('\'=HYPERLINK("http://bad")', $row[8]);
        $this->assertSame('-1', $row[5]);
    }

    public function test_roles_without_reports_are_refused(): void
    {
        foreach (['employee', 'technician'] as $name) {
            $this->loginAs($name);
            $this->get(self::URL)->assertForbidden();
            $this->get(self::URL.'/export')->assertForbidden();
        }
    }
}

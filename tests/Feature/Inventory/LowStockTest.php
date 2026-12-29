<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LowStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->actingAs(User::where('email', 'storekeeper@aaib.test')->sole());
    }

    public function test_stock_page_warns_about_low_items_in_that_office_only(): void
    {
        // Head office: A3 paper 4 of 5, toner 3 of 4. HDMI cables were never stocked there.
        $this->get('/inventory/stock')->assertSee('2 items at Head Office are at or below the reorder level.');
        $this->get('/inventory/stock?low=1')->assertSee('TON-BLK')->assertSee('PAP-A3')
            ->assertDontSee('PAP-A4')->assertDontSee('CAB-HDMI');

        $this->actingAs(User::where('email', 'kandy.storekeeper@aaib.test')->sole());
        $this->get('/inventory/stock?low=1')->assertSee('PAP-A4')->assertSee('SOAP-HND')->assertDontSee('TON-BLK');
    }

    public function test_alert_starts_exactly_at_the_reorder_level(): void
    {
        $head = Office::where('code', 'HO')->sole();
        $toner = InventoryItem::where('code', 'TON-BLK')->sole(); // reorder level 4
        $isLow = fn () => InventoryItem::lowAt($head->id)->whereKey($toner->id)->exists();

        OfficeStock::adjustTo($head, $toner, 5, auth()->user(), 'Count');
        $this->assertFalse($isLow());
        OfficeStock::adjustTo($head, $toner, 4, auth()->user(), 'Count');
        $this->assertTrue($isLow());
        OfficeStock::adjustTo($head, $toner, 0, auth()->user(), 'Count');
        $this->assertTrue($isLow());
    }

    public function test_no_alert_when_nothing_is_low(): void
    {
        InventoryItem::query()->update(['reorder_level' => 0]);

        $this->get('/inventory/stock')->assertOk()->assertDontSee('reorder level.');
    }
}

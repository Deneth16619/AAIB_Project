<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransaction;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private Office $head;

    private Office $kandy;

    private InventoryItem $toner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->head = Office::where('code', 'HO')->sole();
        $this->kandy = Office::where('code', 'KDY')->sole();
        $this->toner = InventoryItem::where('code', 'TON-BLK')->sole(); // 3 at head office, none in Kandy
        $this->loginAs('storekeeper');
    }

    private function loginAs(string $name): void
    {
        $this->actingAs(User::where('email', "$name@aaib.test")->sole());
    }

    private function data(array $changes = []): array
    {
        return $changes + ['office_id' => $this->head->id, 'inventory_item_id' => $this->toner->id, 'quantity' => 2];
    }

    private function quantity(?Office $office = null): int
    {
        return (int) OfficeStock::where('office_id', ($office ?? $this->head)->id)
            ->where('inventory_item_id', $this->toner->id)->value('quantity');
    }

    public function test_receive_issue_and_adjust_update_stock_and_history(): void
    {
        $this->post('/inventory/stock/receive', $this->data(['quantity' => 10, 'note' => 'Invoice 55']))->assertSessionHasNoErrors();
        $this->assertSame(13, $this->quantity());
        $this->post('/inventory/stock/issue', $this->data(['quantity' => 4]))->assertSessionHasNoErrors();
        $this->assertSame(9, $this->quantity());
        $this->post('/inventory/stock/adjust', $this->data(['quantity' => 7, 'note' => 'Two damaged']))->assertSessionHasNoErrors();
        $this->assertSame(7, $this->quantity());

        $this->assertSame(
            [['receive', 3, 3], ['receive', 10, 13], ['issue', -4, 9], ['adjust', -2, 7]],
            StockTransaction::where('inventory_item_id', $this->toner->id)->orderBy('id')->get()
                ->map(fn ($row) => [$row->type->value, $row->quantity, $row->balance_after])->all()
        );
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock.adjust', 'user_id' => auth()->id()]);
    }

    public function test_stock_never_goes_below_zero(): void
    {
        $history = StockTransaction::count();

        $this->post('/inventory/stock/issue', $this->data(['quantity' => 4]))->assertSessionHasErrors('quantity');
        $this->assertSame(3, $this->quantity());
        $this->assertSame($history, StockTransaction::count());

        $this->post('/inventory/stock/issue', $this->data(['quantity' => 3]))->assertSessionHasNoErrors();
        $this->assertSame(0, $this->quantity());
    }

    public function test_stock_form_is_validated(): void
    {
        $this->post('/inventory/stock/adjust', $this->data(['quantity' => 1]))->assertSessionHasErrors('note');
        $this->post('/inventory/stock/adjust', $this->data(['quantity' => 3, 'note' => 'Same']))->assertSessionHasErrors('quantity');

        foreach ([0, -5, 1.5, 'abc', 1000001] as $quantity) {
            $this->post('/inventory/stock/receive', $this->data(['quantity' => $quantity]))->assertSessionHasErrors('quantity');
        }

        $marker = InventoryItem::where('code', 'MRK-WB')->sole();
        $marker->update(['is_active' => false]);
        $this->post('/inventory/stock/receive', $this->data(['inventory_item_id' => $marker->id]))->assertSessionHasErrors('inventory_item_id');
        $this->post('/inventory/stock/steal', $this->data())->assertNotFound();
        $this->assertSame(3, $this->quantity());
    }

    public function test_store_keeper_works_only_with_their_own_office(): void
    {
        $this->post('/inventory/stock/receive', $this->data(['office_id' => $this->kandy->id]))->assertSessionHasErrors('office_id');
        $this->get("/inventory/stock?office={$this->kandy->id}")->assertSessionHasErrors('office');
        $this->get("/inventory/stock/history?office={$this->kandy->id}")->assertSessionHasErrors('office');
        $this->get('/inventory/stock/history')->assertOk()->assertDontSee('Kandy Branch');

        $this->loginAs('admin');
        $this->post('/inventory/stock/receive', $this->data(['office_id' => $this->kandy->id]))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->quantity($this->kandy));
        $this->assertSame(3, $this->quantity());
        $this->get('/inventory/stock/history')->assertSee('Kandy Branch');
    }

    public function test_pages_show_stock_and_filter_history(): void
    {
        $this->get('/inventory/stock')->assertOk()->assertSee('Head Office')->assertSee('120 ream');

        foreach (['receive', 'issue', 'adjust'] as $action) {
            $this->get("/inventory/stock/$action?item={$this->toner->id}")->assertOk();
        }

        $this->post('/inventory/stock/issue', $this->data(['note' => 'For finance']));
        $this->get('/inventory/stock/history?type=issue')->assertSee('For finance')->assertDontSee('Opening stock');
        $this->get('/inventory/stock/history?from='.now()->addDay()->format('Y-m-d'))->assertSee('No stock changes found.');
        $this->get('/inventory/stock/history?to='.now()->format('Y-m-d'))->assertSee('For finance');
    }

    public function test_office_manager_can_only_view(): void
    {
        $this->loginAs('manager');

        $this->get('/inventory/stock')->assertOk()->assertDontSee('Receive');
        $this->get('/inventory/stock/history')->assertOk();
        $this->get('/inventory/stock/receive')->assertForbidden();
        $this->post('/inventory/stock/receive', $this->data())->assertForbidden();
    }

    public function test_employee_cannot_open_stock(): void
    {
        $this->loginAs('employee');

        $this->get('/inventory/stock')->assertForbidden();
        $this->get('/inventory/stock/history')->assertForbidden();
    }

    public function test_item_in_stock_cannot_be_deactivated(): void
    {
        $this->patch("/inventory/items/{$this->toner->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');
        $this->assertTrue($this->toner->fresh()->is_active);
    }

    public function test_sample_stock_is_added_once_and_matches_its_history(): void
    {
        $this->seed(InventorySampleSeeder::class);

        $this->assertSame(3, $this->quantity());
        $this->assertSame((int) OfficeStock::sum('quantity'), (int) StockTransaction::sum('quantity'));
    }
}

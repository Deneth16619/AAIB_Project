<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockTransfer;
use App\Models\Inventory\StockTransferStatus;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->loginAs('storekeeper');
    }

    private function loginAs(string $name): void
    {
        $this->actingAs(User::where('email', "$name@aaib.test")->sole());
    }

    private function officeId(string $code): int
    {
        return Office::where('code', $code)->sole()->id;
    }

    private function item(string $code): InventoryItem
    {
        return InventoryItem::where('code', $code)->sole();
    }

    private function quantity(string $office, string $item): int
    {
        return (int) OfficeStock::where('office_id', $this->officeId($office))
            ->where('inventory_item_id', $this->item($item)->id)->value('quantity');
    }

    private function data(array $quantities = ['PEN-BLU' => 5, 'PAP-A4' => 10]): array
    {
        return [
            'from_office_id' => $this->officeId('HO'),
            'to_office_id' => $this->officeId('KDY'),
            'items' => collect($quantities)->map(fn ($quantity, $code) => [
                'inventory_item_id' => $this->item($code)->id, 'quantity' => $quantity,
            ])->values()->all(),
        ];
    }

    private function createTransfer(array $quantities = ['PEN-BLU' => 5, 'PAP-A4' => 10]): StockTransfer
    {
        $this->post('/inventory/transfers', $this->data($quantities))->assertSessionHasNoErrors();

        return StockTransfer::latest('id')->first();
    }

    public function test_stock_leaves_when_sent_and_arrives_when_confirmed(): void
    {
        [$headPens, $kandyPens, $headPaper, $kandyPaper] = [
            $this->quantity('HO', 'PEN-BLU'), $this->quantity('KDY', 'PEN-BLU'),
            $this->quantity('HO', 'PAP-A4'), $this->quantity('KDY', 'PAP-A4'),
        ];
        $this->get('/inventory/transfers/create')->assertOk();
        $transfer = $this->createTransfer();
        $url = "/inventory/transfers/{$transfer->id}";
        $this->assertSame($headPens, $this->quantity('HO', 'PEN-BLU'));
        $this->post("$url/receive")->assertNotFound();

        $this->get($url)->assertSee('Send transfer')->assertSee('Cancel transfer');
        $this->post("$url/send")->assertSessionHasNoErrors();
        $this->assertSame($headPens - 5, $this->quantity('HO', 'PEN-BLU'));
        $this->assertSame($headPaper - 10, $this->quantity('HO', 'PAP-A4'));
        $this->assertSame($kandyPens, $this->quantity('KDY', 'PEN-BLU'));

        // Sending twice, cancelling after sending, and confirming as the sender must all fail.
        $this->post("$url/send")->assertSessionHasErrors('status');
        $this->post("$url/cancel")->assertSessionHasErrors('status');
        $this->get($url)->assertDontSee('Confirm receipt');
        $this->post("$url/receive")->assertNotFound();
        $this->assertSame($headPens - 5, $this->quantity('HO', 'PEN-BLU'));

        $this->loginAs('kandy.storekeeper');
        $this->get($url)->assertSee('Confirm receipt');
        $this->post("$url/receive")->assertSessionHasNoErrors();
        $this->post("$url/receive")->assertSessionHasErrors('status');
        $this->assertSame($kandyPens + 5, $this->quantity('KDY', 'PEN-BLU'));
        $this->assertSame($kandyPaper + 10, $this->quantity('KDY', 'PAP-A4'));
        $this->assertSame(StockTransferStatus::Received, $transfer->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock_transfer.received', 'auditable_id' => $transfer->id]);
        $this->get('/inventory/stock/history?type=transfer_in')->assertSee("Transfer #{$transfer->id}");
    }

    public function test_nothing_is_sent_when_one_item_is_short(): void
    {
        $pens = $this->quantity('HO', 'PEN-BLU');
        $transfer = $this->createTransfer(['PEN-BLU' => 1, 'TON-BLK' => 500]);

        $this->post("/inventory/transfers/{$transfer->id}/send")->assertSessionHasErrors('quantity');
        $this->assertSame(StockTransferStatus::Draft, $transfer->fresh()->status);
        $this->assertSame($pens, $this->quantity('HO', 'PEN-BLU'));
    }

    public function test_cancelled_transfer_cannot_be_sent(): void
    {
        $pens = $this->quantity('HO', 'PEN-BLU');
        $transfer = $this->createTransfer();

        $this->post("/inventory/transfers/{$transfer->id}/cancel")->assertSessionHasNoErrors();
        $this->post("/inventory/transfers/{$transfer->id}/send")->assertSessionHasErrors('status');
        $this->assertSame($pens, $this->quantity('HO', 'PEN-BLU'));
    }

    public function test_form_is_validated(): void
    {
        $url = '/inventory/transfers';

        $this->post($url, [])->assertSessionHasErrors(['from_office_id', 'to_office_id', 'items']);
        $this->post($url, ['to_office_id' => $this->officeId('HO')] + $this->data())->assertSessionHasErrors('to_office_id');
        $this->post($url, ['from_office_id' => $this->officeId('KDY'), 'to_office_id' => $this->officeId('HO')] + $this->data())
            ->assertSessionHasErrors('from_office_id');
        $this->post($url, $this->data(['PEN-BLU' => -1]))->assertSessionHasErrors('items.0.quantity');
    }

    public function test_only_the_two_offices_and_the_right_roles_can_use_a_transfer(): void
    {
        $transfer = $this->createTransfer();
        $url = "/inventory/transfers/{$transfer->id}";

        $this->loginAs('kandy.storekeeper');
        $this->get($url)->assertOk()->assertDontSee('Send transfer');
        $this->post("$url/send")->assertNotFound();
        $this->post("$url/cancel")->assertNotFound();

        $this->loginAs('manager');
        $this->get('/inventory/transfers?status=draft')->assertOk()->assertSee("#{$transfer->id}")->assertDontSee('New transfer');
        $this->get($url)->assertOk()->assertDontSee('Send transfer');
        $this->get('/inventory/transfers/create')->assertForbidden();
        $this->post("$url/send")->assertForbidden();

        $outsider = $this->userWithRole('store-keeper');
        $outsider->update(['office_id' => $this->officeId('CEN')]);
        $this->actingAs($outsider)->get($url)->assertNotFound();
    }

    public function test_item_on_its_way_cannot_be_deactivated(): void
    {
        $paper = $this->item('PAP-A3');
        $transfer = $this->createTransfer(['PAP-A3' => $this->quantity('HO', 'PAP-A3')]);
        $this->post("/inventory/transfers/{$transfer->id}/send")->assertSessionHasNoErrors();

        $this->patch("/inventory/items/{$paper->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');
        $this->assertTrue($paper->fresh()->is_active);
    }
}

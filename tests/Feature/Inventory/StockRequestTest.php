<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\OfficeStock;
use App\Models\Inventory\StockRequest;
use App\Models\Inventory\StockRequestStatus;
use App\Models\Inventory\StockTransaction;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
    }

    private function loginAs(string $name): User
    {
        $this->actingAs($user = User::where('email', "$name@aaib.test")->sole());

        return $user;
    }

    private function line(string $code, mixed $quantity): array
    {
        return ['inventory_item_id' => InventoryItem::where('code', $code)->sole()->id, 'quantity' => $quantity];
    }

    private function createRequest(array $lines, string $user = 'employee'): StockRequest
    {
        $this->loginAs($user);
        $this->post('/inventory/stock-requests', ['purpose' => 'Test purpose', 'items' => $lines])->assertSessionHasNoErrors();

        return StockRequest::latest('id')->first();
    }

    private function quantity(string $code): int
    {
        return OfficeStock::whereRelation('office', 'code', 'HO')->whereRelation('item', 'code', $code)->value('quantity');
    }

    public function test_request_is_created_approved_and_issued(): void
    {
        $pens = $this->quantity('PEN-BLU');
        $mice = $this->quantity('MOU-USB');
        $request = $this->createRequest([$this->line('PEN-BLU', 3), ['inventory_item_id' => '', 'quantity' => ''], $this->line('MOU-USB', 2)]);
        $this->assertSame(2, $request->lines()->count());
        $this->get("/inventory/stock-requests/{$request->id}")->assertOk()->assertSee('Test purpose')->assertDontSee('In stock now');

        // It cannot be issued before it is approved.
        $this->loginAs('storekeeper');
        $this->post("/inventory/stock-requests/{$request->id}/issue")->assertSessionHasErrors('status');

        $this->loginAs('manager');
        $this->get("/inventory/stock-requests/{$request->id}")->assertSee('Approve')->assertSee('In stock now');
        $this->post("/inventory/stock-requests/{$request->id}/decide", ['decision' => 'approve'])->assertSessionHasNoErrors();
        $this->assertSame($pens, $this->quantity('PEN-BLU'));

        $keeper = $this->loginAs('storekeeper');
        $this->get("/inventory/stock-requests/{$request->id}")->assertSee('Issue items');
        $this->post("/inventory/stock-requests/{$request->id}/issue")->assertSessionHasNoErrors();
        $this->assertSame(StockRequestStatus::Issued, $request->fresh()->status);
        $this->assertSame($keeper->id, $request->fresh()->issued_by);
        $this->assertSame($pens - 3, $this->quantity('PEN-BLU'));
        $this->assertSame($mice - 2, $this->quantity('MOU-USB'));
        $this->assertSame(2, StockTransaction::whereMorphedTo('reference', $request)->count());

        // A second click must not take stock again.
        $this->post("/inventory/stock-requests/{$request->id}/issue")->assertSessionHasErrors('status');
        $this->assertSame($pens - 3, $this->quantity('PEN-BLU'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock_request.issued', 'auditable_id' => $request->id]);
    }

    public function test_nothing_is_issued_when_one_item_is_short(): void
    {
        $pens = $this->quantity('PEN-BLU');
        $request = $this->createRequest([$this->line('PEN-BLU', 1), $this->line('MOU-USB', 5000)]);
        $request->decide(true, $this->loginAs('manager'));

        $this->loginAs('storekeeper');
        $this->post("/inventory/stock-requests/{$request->id}/issue")->assertSessionHasErrors('quantity');
        $this->assertSame(StockRequestStatus::Approved, $request->fresh()->status);
        $this->assertSame($pens, $this->quantity('PEN-BLU'));
    }

    public function test_rejecting_needs_a_reason_and_is_final(): void
    {
        $request = $this->createRequest([$this->line('PEN-BLU', 1)]);
        $this->loginAs('manager');
        $url = "/inventory/stock-requests/{$request->id}/decide";

        $this->post($url, ['decision' => 'reject'])->assertSessionHasErrors('decision_note');
        $this->post($url, ['decision' => 'reject', 'decision_note' => 'Not needed'])->assertSessionHasNoErrors();
        $this->assertSame(StockRequestStatus::Rejected, $request->fresh()->status);
        $this->post($url, ['decision' => 'approve'])->assertSessionHasErrors('status');
    }

    public function test_nobody_decides_their_own_request(): void
    {
        $request = $this->createRequest([$this->line('PEN-BLU', 1)], 'manager');

        $this->post("/inventory/stock-requests/{$request->id}/decide", ['decision' => 'approve'])->assertForbidden();
    }

    public function test_form_is_validated(): void
    {
        $this->loginAs('employee');
        $url = '/inventory/stock-requests';
        $this->get("$url/create")->assertOk();

        $this->post($url, [])->assertSessionHasErrors(['purpose', 'items']);
        $this->post($url, ['purpose' => 'x', 'items' => 'text'])->assertSessionHasErrors('items');
        $this->post($url, ['purpose' => 'x', 'items' => [$this->line('PEN-BLU', 0)]])->assertSessionHasErrors('items.0.quantity');
        $this->post($url, ['purpose' => 'x', 'items' => [$this->line('PEN-BLU', 1), $this->line('PEN-BLU', 2)]])
            ->assertSessionHasErrors('items.0.inventory_item_id');
    }

    public function test_people_see_only_the_requests_they_should(): void
    {
        $request = $this->createRequest([$this->line('PEN-BLU', 1)]);
        $url = "/inventory/stock-requests/{$request->id}";

        $this->loginAs('technician');
        $this->get($url)->assertNotFound();
        $this->post("$url/decide", ['decision' => 'approve'])->assertForbidden();
        $this->post("$url/issue")->assertForbidden();

        $this->loginAs('kandy.manager');
        $this->get($url)->assertNotFound();
        $this->post("$url/decide", ['decision' => 'approve'])->assertNotFound();
        $this->get('/inventory/stock-requests')->assertOk()->assertDontSee('Test purpose');

        $this->loginAs('manager');
        $this->get('/inventory/stock-requests?status=pending')->assertSee('Test purpose');
        $this->get('/inventory/stock-requests?status=issued')->assertDontSee('Test purpose');
    }
}

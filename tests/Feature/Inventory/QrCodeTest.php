<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Asset;
use App\Models\Inventory\InventoryItem;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        config(['app.url' => 'https://stock.example.test']);
        $this->loginAs('storekeeper');
    }

    private function loginAs(string $name): void
    {
        $this->actingAs(User::where('email', "$name@aaib.test")->sole());
    }

    public function test_codes_are_shown_for_items_and_assets(): void
    {
        $this->get('/inventory/qr-codes')->assertOk()->assertSee('<svg', false)->assertSee('PAP-A4')->assertDontSee('works only on this computer');
        $this->get('/inventory/qr-codes?type=assets')->assertSee('LAP-001')->assertDontSee('LAP-003');
        $this->get('/inventory/qr-codes?q=toner')->assertSee('TON-BLK')->assertDontSee('PAP-A4');

        config(['app.url' => 'http://localhost:8000']);
        $this->get('/inventory/qr-codes')->assertSee('works only on this computer');
    }

    public function test_only_chosen_labels_from_the_users_office_are_printed(): void
    {
        $laptop = Asset::where('code', 'LAP-001')->sole();
        $kandyLaptop = Asset::where('code', 'LAP-003')->sole();

        $this->get('/inventory/qr-codes/labels?'.http_build_query(['type' => 'assets', 'ids' => [$laptop->id, $kandyLaptop->id]]))
            ->assertOk()->assertSee('LAP-001')->assertSee('1 label')->assertDontSee('LAP-003')->assertDontSee('LAP-002');
        $this->get('/inventory/qr-codes/labels?type=items')->assertSessionHasErrors('ids');
    }

    public function test_technician_can_view_codes_but_not_print(): void
    {
        $this->loginAs('technician');

        $this->get('/inventory/qr-codes')->assertOk()->assertDontSee('Print selected labels');
        $this->get('/inventory/qr-codes/labels?type=items&ids[]=1')->assertForbidden();
    }

    public function test_scan_opens_the_page_after_login(): void
    {
        $item = InventoryItem::where('code', 'PAP-A4')->sole();
        $asset = Asset::where('code', 'LAP-001')->sole();

        foreach (["/inventory/items/{$item->id}" => 'A4 paper 80gsm', "/inventory/assets/{$asset->id}" => 'Dell Latitude laptop'] as $url => $text) {
            auth()->logout();
            $user = $this->userWithRole('store-keeper');
            $user->update(['office_id' => $asset->office_id]);

            $this->get($url)->assertRedirect('/login');
            $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($url);
            $this->get($url)->assertOk()->assertSee($text);
        }
    }

    public function test_item_page_shows_stock_only_for_the_users_office(): void
    {
        $url = '/inventory/items/'.InventoryItem::where('code', 'PAP-A4')->sole()->id;

        $this->get($url)->assertSee('Head Office')->assertDontSee('Kandy Branch');
        $this->loginAs('technician');
        $this->get($url)->assertOk()->assertDontSee('In stock');
        $this->loginAs('employee');
        $this->get($url)->assertForbidden();
    }
}

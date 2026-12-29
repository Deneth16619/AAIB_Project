<?php

namespace Tests\Feature\Inventory;

use App\Models\AuditLog;
use App\Models\Inventory\InventoryItem;
use App\Models\Inventory\ItemCategory;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ItemsAndCategoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->actingAs($this->userWithRole('store-keeper'));
    }

    private function category(string $name): ItemCategory
    {
        return ItemCategory::where('name', $name)->sole();
    }

    private function item(string $code): InventoryItem
    {
        return InventoryItem::where('code', $code)->sole();
    }

    private function itemData(array $changes = []): array
    {
        return $changes + [
            'code' => 'new-1', 'name' => 'New item', 'unit' => 'pcs', 'reorder_level' => 3,
            'item_category_id' => $this->category('Paper')->id,
        ];
    }

    public function test_sample_data_can_be_seeded_twice(): void
    {
        $before = [ItemCategory::count(), InventoryItem::count()];
        $this->seed(InventorySampleSeeder::class);

        $this->assertSame($before, [ItemCategory::count(), InventoryItem::count()]);
    }

    public function test_store_keeper_adds_and_edits_an_item_with_audit_logs(): void
    {
        $this->get('/inventory/items/create')->assertOk();
        $this->post('/inventory/items', $this->itemData())->assertRedirect('/inventory/items');
        $item = $this->item('NEW-1');
        $this->assertTrue($item->is_active);

        $this->get("/inventory/items/{$item->id}/edit")->assertOk()->assertSee('New item');
        $this->put("/inventory/items/{$item->id}", $this->itemData(['reorder_level' => 9]))->assertSessionHasNoErrors();
        $this->assertSame(9, $item->fresh()->reorder_level);

        $log = AuditLog::where('action', 'item.updated')->sole();
        $this->assertEquals(['reorder_level' => 3], $log->old_values);
        $this->assertEquals(['reorder_level' => 9], $log->new_values);
        $this->assertDatabaseHas('audit_logs', ['action' => 'item.created', 'auditable_id' => $item->id]);
    }

    public function test_item_form_is_validated(): void
    {
        $this->post('/inventory/items', $this->itemData(['code' => 'pap-a4']))->assertSessionHasErrors('code');
        $this->post('/inventory/items', $this->itemData(['code' => 'has space']))->assertSessionHasErrors('code');
        $this->post('/inventory/items', $this->itemData(['reorder_level' => -1]))->assertSessionHasErrors('reorder_level');
        $this->post('/inventory/items', $this->itemData(['item_category_id' => 9999]))->assertSessionHasErrors('item_category_id');
        $this->post('/inventory/items', [])->assertSessionHasErrors(['code', 'name', 'unit', 'reorder_level', 'item_category_id']);
    }

    public function test_items_can_be_searched_and_filtered(): void
    {
        $this->get('/inventory/items?q=toner')->assertSee('TON-BLK')->assertDontSee('PAP-A4');
        $this->get('/inventory/items?q=pap-a')->assertSee('PAP-A4')->assertSee('PAP-A3')->assertDontSee('TON-BLK');
        // A main category includes its subcategories.
        $this->get('/inventory/items?category='.$this->category('Stationery')->id)
            ->assertSee('PAP-A4')->assertSee('PEN-BLU')->assertDontSee('TON-BLK');
    }

    public function test_deactivated_item_leaves_the_default_list(): void
    {
        $item = $this->item('MRK-WB');
        $this->patch("/inventory/items/{$item->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();

        $this->assertFalse($item->fresh()->is_active);
        $this->get('/inventory/items')->assertDontSee('Whiteboard marker');
        $this->get('/inventory/items?status=inactive')->assertSee('Whiteboard marker');
        $this->assertDatabaseHas('audit_logs', ['action' => 'item.deactivated', 'auditable_id' => $item->id]);
    }

    public function test_categories_have_only_two_levels(): void
    {
        $main = $this->category('Stationery');
        $sub = $this->category('Paper');

        $this->get('/inventory/categories/create')->assertOk();
        $this->post('/inventory/categories', ['name' => 'Files', 'parent_id' => $main->id])->assertSessionHasNoErrors();
        $this->assertSame($main->id, $this->category('Files')->parent_id);

        $this->post('/inventory/categories', ['name' => 'Too deep', 'parent_id' => $sub->id])->assertSessionHasErrors('parent_id');
        $this->put("/inventory/categories/{$main->id}", ['name' => 'Stationery', 'parent_id' => $main->id])->assertSessionHasErrors('parent_id');
        $this->put("/inventory/categories/{$main->id}", ['name' => 'Stationery', 'parent_id' => $this->category('Cleaning')->id])
            ->assertSessionHasErrors('parent_id');
    }

    public function test_category_name_is_unique_within_its_level(): void
    {
        $this->post('/inventory/categories', ['name' => 'Stationery'])->assertSessionHasErrors('name');
        $this->post('/inventory/categories', ['name' => 'Paper', 'parent_id' => $this->category('Stationery')->id])->assertSessionHasErrors('name');
        $this->post('/inventory/categories', ['name' => 'Paper', 'parent_id' => $this->category('Cleaning')->id])->assertSessionHasNoErrors();
    }

    public function test_category_in_use_cannot_be_deactivated(): void
    {
        $main = $this->category('Cleaning');
        $sub = $this->category('Washroom');

        $this->patch("/inventory/categories/{$main->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');
        $this->patch("/inventory/categories/{$sub->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');

        $sub->items()->update(['is_active' => false]);
        $this->patch("/inventory/categories/{$sub->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();
        $this->patch("/inventory/categories/{$main->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();

        // Nothing under an inactive category can be switched on or added.
        $this->patch("/inventory/categories/{$sub->id}/status", ['is_active' => 1])->assertSessionHasErrors('status');
        $item = $this->item('SOAP-HND');
        $this->patch("/inventory/items/{$item->id}/status", ['is_active' => 1])->assertSessionHasErrors('status');
        $this->post('/inventory/items', $this->itemData(['item_category_id' => $sub->id]))->assertSessionHasErrors('item_category_id');
    }

    public function test_categories_can_be_searched(): void
    {
        $this->get('/inventory/categories?q=clean')->assertSee('Washroom')->assertDontSee('Printer supplies');
    }

    public function test_view_only_roles_cannot_change_anything(): void
    {
        $item = $this->item('PAP-A4');
        $category = $this->category('Paper');
        $this->actingAs($this->userWithRole('office-manager'));

        $this->get('/inventory/items')->assertOk()->assertDontSee('Add item')->assertDontSee('Deactivate');
        $this->get('/inventory/categories')->assertOk()->assertDontSee('Add category')->assertDontSee('Deactivate');

        foreach (["items/{$item->id}", "categories/{$category->id}"] as $path) {
            $this->get("/inventory/$path/edit")->assertForbidden();
            $this->put("/inventory/$path")->assertForbidden();
            $this->patch("/inventory/$path/status", ['is_active' => 0])->assertForbidden();
        }

        foreach (['items', 'categories'] as $path) {
            $this->get("/inventory/$path/create")->assertForbidden();
            $this->post("/inventory/$path")->assertForbidden();
        }
    }
}

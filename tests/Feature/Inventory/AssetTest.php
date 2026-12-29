<?php

namespace Tests\Feature\Inventory;

use App\Models\Inventory\Asset;
use App\Models\Inventory\AssetAssignment;
use App\Models\Inventory\AssetStatus;
use App\Models\Inventory\ItemCategory;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Inventory\InventorySampleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AssetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(InventorySampleSeeder::class);
        $this->loginAs('storekeeper');
    }

    private function user(string $name): User
    {
        return User::where('email', "$name@aaib.test")->sole();
    }

    private function loginAs(string $name): void
    {
        $this->actingAs($this->user($name));
    }

    private function asset(string $code): Asset
    {
        return Asset::where('code', $code)->sole();
    }

    private function url(string $code, string $action = ''): string
    {
        return rtrim("/inventory/assets/{$this->asset($code)->id}/$action", '/');
    }

    /** Laravel's fake files guess the type from the name. A real one is checked by its content. */
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'aaib');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return new UploadedFile($path, $name, test: true);
    }

    private function data(array $changes = []): array
    {
        return $changes + [
            'office_id' => Office::where('code', 'HO')->sole()->id, 'code' => 'tab-1', 'name' => 'Samsung tablet',
            'item_category_id' => ItemCategory::where('name', 'Computers')->sole()->id, 'serial_no' => 'SM-1',
            'purchase_date' => '2026-01-10', 'purchase_cost' => '45000.50', 'warranty_until' => '2027-01-10',
        ];
    }

    public function test_asset_is_registered_edited_and_searched(): void
    {
        $this->get('/inventory/assets/create')->assertOk();
        $this->post('/inventory/assets', $this->data())->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Available, $this->asset('TAB-1')->status);
        $this->get($this->url('TAB-1', 'edit'))->assertOk()->assertSee('45000.50')->assertSee('2026-01-10');
        $this->put($this->url('TAB-1'), $this->data(['serial_no' => 'SM-2']))->assertSessionHasNoErrors();

        $this->get($this->url('TAB-1'))->assertSee('SM-2')->assertSee('Registered')->assertSee('Details changed');
        $this->get('/inventory/assets?q=sm-2')->assertSee('TAB-1')->assertDontSee('LAP-001');
        $this->get('/inventory/assets?status=assigned')->assertSee('LAP-001')->assertDontSee('TAB-1');
        $this->get('/inventory/assets?category='.ItemCategory::where('name', 'Equipment')->sole()->id)->assertSee('TAB-1');
    }

    public function test_asset_form_is_validated(): void
    {
        $this->post('/inventory/assets', [])->assertSessionHasErrors('office_id');
        $this->post('/inventory/assets', $this->data(['code' => 'lap-001']))->assertSessionHasErrors('code');
        $this->post('/inventory/assets', $this->data(['purchase_cost' => -1]))->assertSessionHasErrors('purchase_cost');
        $this->post('/inventory/assets', $this->data(['warranty_until' => '2025-01-01']))->assertSessionHasErrors('warranty_until');
        $this->post('/inventory/assets', $this->data(['purchase_date' => now()->addDays(2)->format('Y-m-d')]))->assertSessionHasErrors('purchase_date');
        $this->post('/inventory/assets', $this->data(['office_id' => Office::where('code', 'KDY')->sole()->id]))->assertSessionHasErrors('office_id');
    }

    public function test_asset_has_one_active_assignment_and_can_be_returned(): void
    {
        $manager = $this->user('manager');
        $technician = $this->user('technician');
        $this->get($this->url('LAP-002', 'assign'))->assertOk()->assertSee($manager->name)->assertDontSee('Kandy Manager');
        $this->post($this->url('LAP-002', 'assign'), ['user_id' => $manager->id])->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Assigned, $this->asset('LAP-002')->status);

        $this->post($this->url('LAP-002', 'assign'), ['user_id' => $technician->id])->assertSessionHasErrors('status');
        $this->post($this->url('LAP-002', 'transfer'), ['to_office_id' => Office::where('code', 'KDY')->sole()->id])->assertSessionHasErrors('status');

        $this->get($this->url('LAP-002', 'return'))->assertOk();
        $this->post($this->url('LAP-002', 'return'), ['note' => 'Small scratch'])->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Available, $this->asset('LAP-002')->status);
        $this->post($this->url('LAP-002', 'return'))->assertSessionHasErrors('status');

        $this->post($this->url('LAP-002', 'assign'), ['user_id' => $technician->id])->assertSessionHasNoErrors();
        $this->get($this->url('LAP-002'))->assertSee("Assigned to {$manager->name}")->assertSee('Small scratch')
            ->assertSee("Assigned to {$technician->name}");
        $this->assertDatabaseHas('audit_logs', ['action' => 'asset.returned', 'auditable_id' => $this->asset('LAP-002')->id]);
    }

    public function test_database_refuses_a_second_active_assignment(): void
    {
        $asset = $this->asset('LAP-001');
        $this->expectException(UniqueConstraintViolationException::class);

        AssetAssignment::create([
            'asset_id' => $asset->id, 'active_asset_id' => $asset->id, 'user_id' => auth()->id(),
            'assigned_by' => auth()->id(), 'assigned_at' => now(),
        ]);
    }

    public function test_asset_is_assigned_only_to_active_people_in_its_office(): void
    {
        $this->post($this->url('LAP-002', 'assign'), ['user_id' => $this->user('kandy.manager')->id])->assertSessionHasErrors('user_id');
        $this->user('employee')->update(['is_active' => false]);
        $this->post($this->url('LAP-002', 'assign'), ['user_id' => $this->user('employee')->id])->assertSessionHasErrors('user_id');
    }

    public function test_asset_moves_to_another_office(): void
    {
        $kandy = Office::where('code', 'KDY')->sole();
        $url = $this->url('LAP-002');
        $this->get("$url/transfer")->assertOk();
        $this->post("$url/transfer", ['to_office_id' => $this->asset('LAP-002')->office_id])->assertSessionHasErrors('to_office_id');
        $this->post("$url/transfer", ['to_office_id' => $kandy->id])->assertRedirect('/inventory/assets');

        $this->assertSame($kandy->id, $this->asset('LAP-002')->office_id);
        $this->get($url)->assertNotFound();
        $this->loginAs('kandy.storekeeper');
        $this->get($url)->assertOk()->assertSee('Moved from Head Office to Kandy Branch');
    }

    public function test_technician_records_maintenance_and_assignment_is_kept(): void
    {
        $this->loginAs('technician');
        $today = now()->format('Y-m-d');
        $url = $this->url('LAP-001');
        $this->get("$url/maintenance")->assertOk();
        $this->post("$url/maintenance", ['problem' => '', 'started_on' => $today])->assertSessionHasErrors('problem');
        $this->post("$url/maintenance", ['problem' => 'Broken key', 'started_on' => $today])->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Maintenance, $this->asset('LAP-001')->status);
        $this->post("$url/maintenance", ['problem' => 'Again', 'started_on' => $today])->assertSessionHasErrors('status');

        $this->get("$url/complete")->assertOk();
        $this->post("$url/complete", ['result' => 'Key replaced', 'completed_on' => now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('completed_on');
        $this->post("$url/complete", ['result' => 'Key replaced', 'cost' => '1500', 'completed_on' => $today])->assertSessionHasNoErrors();
        $this->assertSame(AssetStatus::Assigned, $this->asset('LAP-001')->status);
        $this->get($url)->assertSee('Key replaced, Cost 1,500.00');

        // Technicians do not assign or edit.
        $this->get($url)->assertDontSee('Edit details');
        $this->post("$url/return")->assertForbidden();
        $this->get("$url/edit")->assertForbidden();
        $this->get("$url/assign")->assertForbidden();
    }

    public function test_asset_in_maintenance_cannot_be_assigned(): void
    {
        $this->post($this->url('PRJ-001', 'assign'), ['user_id' => $this->user('employee')->id])->assertSessionHasErrors('status');
    }

    public function test_documents_are_checked_and_kept_private(): void
    {
        Storage::fake('local');
        $url = $this->url('LAP-001');
        $this->get("$url/document")->assertOk();

        $bad = [
            UploadedFile::fake()->create('virus.exe', 10),
            $this->realFile('page.pdf', '<?php echo 1;'),
            UploadedFile::fake()->create('big.pdf', 2049, 'application/pdf'),
        ];

        foreach ($bad as $file) {
            $this->post("$url/document", ['document' => $file])->assertSessionHasErrors('document');
        }

        $this->post("$url/document", ['document' => $this->realFile('invoice.pdf', "%PDF-1.4\n%%EOF")])->assertSessionHasNoErrors();
        $document = $this->asset('LAP-001')->documents()->sole();
        Storage::disk('local')->assertExists($document->path);
        $this->assertStringNotContainsString('invoice', $document->path);
        $this->get($url)->assertSee('invoice.pdf');
        $this->get("$url/documents/{$document->id}")->assertOk()->assertDownload('invoice.pdf');

        // Another asset's address, another office, a role without access and a guest are all refused.
        $this->get($this->url('LAP-002', "documents/{$document->id}"))->assertNotFound();
        $this->loginAs('kandy.storekeeper');
        $this->get("$url/documents/{$document->id}")->assertNotFound();
        $this->loginAs('employee');
        $this->get("$url/documents/{$document->id}")->assertForbidden();
        auth()->logout();
        $this->get("$url/documents/{$document->id}")->assertRedirect('/login');
    }

    public function test_view_only_and_other_office_users_cannot_change_assets(): void
    {
        $url = $this->url('LAP-002');

        $this->loginAs('manager');
        $this->get('/inventory/assets')->assertOk()->assertDontSee('Register asset');
        $this->get($url)->assertOk()->assertDontSee('Edit details');
        foreach (['assign', 'return', 'transfer', 'document', 'maintenance', 'complete'] as $action) {
            $this->get("$url/$action")->assertForbidden();
            $this->post("$url/$action")->assertForbidden();
        }

        $this->loginAs('kandy.storekeeper');
        $this->get($url)->assertNotFound();
        $this->put($url, $this->data())->assertNotFound();
        $this->post("$url/assign", ['user_id' => auth()->id()])->assertNotFound();
        $this->get('/inventory/assets')->assertSee('LAP-003')->assertSee('PRN-001')->assertDontSee('LAP-002');
    }
}

<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfficeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
    }

    private function office(string $code): Office
    {
        return Office::where('code', $code)->sole();
    }

    private function data(array $changes = []): array
    {
        return $changes + [
            'name' => 'Nuwara Eliya Branch', 'code' => 'nue', 'type' => 'branch',
            'parent_id' => $this->office('CEN')->id, 'phone' => '+94 52 222 3344',
        ];
    }

    public function test_offices_are_shown_as_a_tree(): void
    {
        $this->get('/core/offices')->assertOk()->assertSeeInOrder([
            'Head Office', 'Central Regional Office', 'Kandy Branch', 'Matale Branch', 'Southern Regional Office', 'Galle Branch',
        ]);
    }

    public function test_offices_can_be_searched_and_filtered(): void
    {
        $this->get('/core/offices?q=kan')->assertSee('Kandy Branch')->assertSee('under Central Regional Office')->assertDontSee('Galle Branch');
        $this->get('/core/offices?type=regional')->assertSee('Southern Regional Office')->assertDontSee('Galle Branch');
        $this->get('/core/offices?status=inactive')->assertSee('No offices found.');
        $this->get('/core/offices?type=moon')->assertSessionHasErrors('type');
    }

    public function test_office_is_added_and_edited_with_audit_logs(): void
    {
        $this->get('/core/offices/create')->assertOk();
        $this->post('/core/offices', $this->data())->assertSessionHasNoErrors();
        $office = $this->office('NUE');

        $this->get("/core/offices/{$office->id}/edit")->assertOk()->assertSee('Nuwara Eliya Branch');
        $this->put("/core/offices/{$office->id}", $this->data(['parent_id' => $this->office('STH')->id]))->assertSessionHasNoErrors();
        $this->assertSame($this->office('STH')->id, $office->fresh()->parent_id);

        $log = AuditLog::where('action', 'office.updated')->sole();
        $this->assertEquals(['parent_id' => $this->office('CEN')->id], $log->old_values);
        $this->assertEquals(['parent_id' => $this->office('STH')->id], $log->new_values);
    }

    public function test_wrong_parent_types_are_refused(): void
    {
        $head = $this->office('HO')->id;
        $region = $this->office('CEN')->id;
        $branch = $this->office('KDY')->id;

        foreach ([['branch', $head], ['branch', $branch], ['branch', null], ['branch', 9999],
            ['regional', $region], ['regional', $branch], ['regional', null]] as [$type, $parent]) {
            $this->post('/core/offices', $this->data(['type' => $type, 'parent_id' => $parent]))->assertSessionHasErrors('parent_id');
        }

        $this->post('/core/offices', $this->data(['type' => 'regional', 'parent_id' => $head]))->assertSessionHasNoErrors();
    }

    public function test_there_is_only_one_head_office(): void
    {
        $this->post('/core/offices', $this->data(['type' => 'head', 'parent_id' => null]))->assertSessionHasErrors('type');

        $head = $this->office('HO');
        $this->put("/core/offices/{$head->id}", ['name' => 'Main Office', 'code' => 'HO', 'type' => 'head', 'parent_id' => $this->office('CEN')->id])
            ->assertSessionHasErrors('parent_id');
        $this->put("/core/offices/{$head->id}", ['name' => 'Main Office', 'code' => 'HO', 'type' => 'head'])->assertSessionHasNoErrors();
        $this->assertSame('Main Office', $head->fresh()->name);
    }

    public function test_offices_cannot_form_a_loop(): void
    {
        $region = $this->office('CEN');
        $data = ['name' => $region->name, 'code' => 'CEN'];

        // Under itself, or turned into a branch while other offices are under it.
        $this->put("/core/offices/{$region->id}", $data + ['type' => 'regional', 'parent_id' => $region->id])->assertSessionHasErrors('parent_id');
        $this->put("/core/offices/{$region->id}", $data + ['type' => 'branch', 'parent_id' => $this->office('STH')->id])->assertSessionHasErrors('type');
        $this->put("/core/offices/{$this->office('HO')->id}", ['name' => 'Head Office', 'code' => 'HO', 'type' => 'regional', 'parent_id' => $region->id])
            ->assertSessionHasErrors(['type', 'parent_id']);
        $this->assertSame($this->office('HO')->id, $region->fresh()->parent_id);
    }

    public function test_form_is_validated(): void
    {
        $this->post('/core/offices', [])->assertSessionHasErrors(['name', 'code', 'type']);
        $this->post('/core/offices', $this->data(['code' => 'kdy']))->assertSessionHasErrors('code');
        $this->post('/core/offices', $this->data(['phone' => 'call me']))->assertSessionHasErrors('phone');
        $this->post('/core/offices', $this->data(['type' => ['branch']]))->assertSessionHasErrors('type');
    }

    public function test_office_in_use_cannot_be_deactivated(): void
    {
        $off = fn (string $code) => $this->patch("/core/offices/{$this->office($code)->id}/status", ['is_active' => 0]);

        $off('HO')->assertSessionHasErrors('status');
        $off('CEN')->assertSessionHasErrors('status');

        $user = User::factory()->create(['office_id' => $this->office('GLE')->id]);
        $off('GLE')->assertSessionHasErrors('status');
        $user->update(['is_active' => false]);
        $department = Department::create(['office_id' => $this->office('GLE')->id, 'name' => 'Claims', 'code' => 'CLM']);
        $off('GLE')->assertSessionHasErrors('status');
        $department->update(['is_active' => false]);
        $off('GLE')->assertSessionHasNoErrors();
        $off('STH')->assertSessionHasNoErrors();
        $this->assertFalse($this->office('STH')->is_active);

        // A branch cannot come back before its regional office, and nothing new goes under an inactive one.
        $this->patch("/core/offices/{$this->office('GLE')->id}/status", ['is_active' => 1])->assertSessionHasErrors('status');
        $this->post('/core/offices', $this->data(['parent_id' => $this->office('STH')->id]))->assertSessionHasErrors('parent_id');
        $this->patch("/core/offices/{$this->office('STH')->id}/status", ['is_active' => 1])->assertSessionHasNoErrors();
        $this->patch("/core/offices/{$this->office('GLE')->id}/status", ['is_active' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'office.deactivated', 'auditable_id' => $this->office('GLE')->id]);
    }

    public function test_office_manager_can_only_view(): void
    {
        $this->actingAs($this->userWithRole('office-manager'));
        $id = $this->office('KDY')->id;

        $this->get('/core/offices')->assertOk()->assertSee('Kandy Branch')->assertDontSee('Add office')->assertDontSee('Deactivate');
        $this->get('/core/offices/create')->assertForbidden();
        $this->post('/core/offices', $this->data())->assertForbidden();
        $this->get("/core/offices/$id/edit")->assertForbidden();
        $this->put("/core/offices/$id", $this->data())->assertForbidden();
        $this->patch("/core/offices/$id/status", ['is_active' => 0])->assertForbidden();
    }
}

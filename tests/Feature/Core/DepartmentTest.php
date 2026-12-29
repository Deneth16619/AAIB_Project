<?php

namespace Tests\Feature\Core;

use App\Models\Department;
use App\Models\Office;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
    }

    private function officeId(string $code): int
    {
        return Office::where('code', $code)->sole()->id;
    }

    private function department(string $code): Department
    {
        return Department::where('code', $code)->sole();
    }

    public function test_department_is_added_edited_and_searched(): void
    {
        $this->get('/core/departments/create')->assertOk();
        $data = ['office_id' => $this->officeId('GLE'), 'name' => 'Marketing', 'code' => 'mkt'];
        $this->post('/core/departments', $data)->assertSessionHasNoErrors();
        $id = $this->department('MKT')->id;

        $this->get("/core/departments/$id/edit")->assertOk()->assertSee('Marketing');
        $this->put("/core/departments/$id", ['name' => 'Digital Marketing'] + $data)->assertSessionHasNoErrors();
        $this->get('/core/departments?q=digital')->assertSee('Digital Marketing')->assertDontSee('Finance');
        $this->get("/core/departments?office={$this->officeId('KDY')}")->assertSee('Claims')->assertDontSee('Digital Marketing');
        $this->assertDatabaseHas('audit_logs', ['action' => 'department.updated', 'auditable_id' => $id]);
    }

    public function test_code_is_unique_in_each_office_only(): void
    {
        $data = ['name' => 'Finance', 'code' => 'FIN'];

        $this->post('/core/departments', $data + ['office_id' => $this->officeId('HO')])->assertSessionHasErrors('code');
        $this->post('/core/departments', $data + ['office_id' => $this->officeId('KDY')])->assertSessionHasNoErrors();
        $this->post('/core/departments', [])->assertSessionHasErrors(['office_id', 'name', 'code']);
        $this->post('/core/departments', $data + ['office_id' => 9999])->assertSessionHasErrors('office_id');
    }

    public function test_department_with_users_stays_active_and_in_its_office(): void
    {
        $finance = $this->department('FIN');
        $this->patch("/core/departments/{$finance->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');
        $this->put("/core/departments/{$finance->id}", ['office_id' => $this->officeId('KDY'), 'name' => 'Finance', 'code' => 'FIN'])
            ->assertSessionHasErrors('office_id');

        $claims = $this->department('CLM');
        $this->patch("/core/departments/{$claims->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($claims->fresh()->is_active);
        $claims->office->update(['is_active' => false]);
        $this->patch("/core/departments/{$claims->id}/status", ['is_active' => 1])->assertSessionHasErrors('status');
    }

    public function test_office_manager_can_only_view(): void
    {
        $this->actingAs($this->userWithRole('office-manager'));
        $id = $this->department('CLM')->id;

        $this->get('/core/departments')->assertOk()->assertSee('Claims')->assertDontSee('Add department');
        $this->get('/core/departments/create')->assertForbidden();
        $this->post('/core/departments')->assertForbidden();
        $this->put("/core/departments/$id")->assertForbidden();
        $this->patch("/core/departments/$id/status", ['is_active' => 0])->assertForbidden();
    }
}

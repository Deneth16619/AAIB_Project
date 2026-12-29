<?php

namespace Tests\Feature\Core;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
    }

    private function role(string $slug): Role
    {
        return Role::where('slug', $slug)->sole();
    }

    private function ids(array $names): array
    {
        return Permission::whereIn('name', $names)->pluck('id')->all();
    }

    public function test_changed_permissions_work_at_once(): void
    {
        $role = $this->role('employee');
        $employee = $this->userWithRole('employee');
        $this->get('/core/roles')->assertOk()->assertSee('Always has every permission');
        $this->get("/core/roles/{$role->id}/edit")->assertOk()->assertSee('View offices');
        $this->put("/core/roles/{$role->id}", ['permissions' => $this->ids(['offices.view'])])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'role.permissions_changed', 'auditable_id' => $role->id]);

        $this->actingAs($employee);
        $this->get('/core/offices')->assertOk();
        $this->get('/ticketing/tickets')->assertForbidden();
    }

    public function test_administrator_role_is_locked(): void
    {
        $role = $this->role('administrator');

        $this->get("/core/roles/{$role->id}/edit")->assertForbidden();
        $this->put("/core/roles/{$role->id}", ['permissions' => []])->assertForbidden();
        $this->assertSame(Permission::count(), $role->permissions()->count());
    }

    public function test_nobody_widens_their_own_role_or_gives_what_they_do_not_have(): void
    {
        $this->role('technician')->permissions()->attach($this->ids(['roles.manage']));
        $this->actingAs($this->userWithRole('technician'));
        $employee = $this->role('employee');
        $before = $employee->permissions()->pluck('permissions.id')->all();

        $this->put("/core/roles/{$this->role('technician')->id}", ['permissions' => $this->ids(['users.manage'])])->assertForbidden();
        $this->put("/core/roles/{$employee->id}", ['permissions' => [...$before, ...$this->ids(['settings.manage'])]])
            ->assertSessionHasErrors('permissions');
        $this->assertEqualsCanonicalizing($before, $employee->permissions()->pluck('permissions.id')->all());
        $this->put("/core/roles/{$employee->id}", ['permissions' => [...$before, ...$this->ids(['maintenance.view'])]])->assertSessionHasNoErrors();
    }

    public function test_other_roles_cannot_open_the_page(): void
    {
        $this->actingAs($this->userWithRole('office-manager'));

        $this->get('/core/roles')->assertForbidden();
        $this->put("/core/roles/{$this->role('employee')->id}", ['permissions' => []])->assertForbidden();
    }
}

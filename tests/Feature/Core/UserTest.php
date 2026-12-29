<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
        $this->actingAs($this->admin = User::where('email', config('aaib.admin.email'))->sole());
    }

    private function user(string $name): User
    {
        return User::where('email', "$name@aaib.test")->sole();
    }

    private function roleId(string $slug): int
    {
        return Role::where('slug', $slug)->sole()->id;
    }

    private function data(array $changes = []): array
    {
        return $changes + [
            'name' => 'Nimal Perera', 'email' => 'Nimal@aaib.test', 'employee_no' => 'E-100', 'phone' => '077 123 4567',
            'office_id' => Office::where('code', 'HO')->sole()->id, 'department_id' => Department::where('code', 'FIN')->sole()->id,
            'password' => 'secret-pass-1', 'password_confirmation' => 'secret-pass-1', 'roles' => [$this->roleId('employee')],
        ];
    }

    /** A user who manages users and roles, but is not an administrator. */
    private function helpDesk(): User
    {
        $role = Role::create(['name' => 'Help Desk', 'slug' => 'help-desk']);
        $role->permissions()->sync(Permission::whereIn('name', ['users.view', 'users.manage', 'roles.manage', 'registrations.approve'])->pluck('id'));

        return $this->userWithRole('help-desk');
    }

    public function test_admin_adds_a_user_who_can_log_in(): void
    {
        $this->get('/core/users/create')->assertOk();
        $this->post('/core/users', $this->data())->assertSessionHasNoErrors();
        $user = $this->user('nimal');
        $this->assertTrue($user->hasRole('employee'));

        // Neither the password nor its hash may be in any log.
        $logs = AuditLog::all()->toJson();
        $this->assertStringNotContainsString('secret-pass-1', $logs);
        $this->assertStringNotContainsString('$2y$', $logs);

        $this->post('/logout');
        $this->post('/login', ['email' => 'nimal@aaib.test', 'password' => 'secret-pass-1'])->assertRedirect('/dashboard');
    }

    public function test_user_form_is_validated(): void
    {
        $this->post('/core/users', [])->assertSessionHasErrors(['name', 'email', 'office_id']);
        $this->post('/core/users', $this->data(['email' => 'Employee@aaib.test']))->assertSessionHasErrors('email');
        $this->post('/core/users', $this->data(['department_id' => Department::where('code', 'CLM')->sole()->id]))->assertSessionHasErrors('department_id');
        $this->post('/core/users', $this->data(['password' => 'short1', 'password_confirmation' => 'short1']))->assertSessionHasErrors('password');
        $this->post('/core/users', $this->data(['password_confirmation' => 'different-1']))->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'nimal@aaib.test']);
    }

    public function test_users_are_edited_searched_and_filtered(): void
    {
        $employee = $this->user('employee');
        $this->get("/core/users/{$employee->id}/edit")->assertOk();
        $this->put("/core/users/{$employee->id}", $this->data(['email' => 'employee@aaib.test', 'name' => 'Kamal Silva']))->assertSessionHasNoErrors();

        $this->get('/core/users?q=e-100')->assertSee('Kamal Silva')->assertDontSee('Kandy Manager');
        $this->get('/core/users?office='.Office::where('code', 'KDY')->sole()->id)->assertSee('Kandy Manager')->assertDontSee('Kamal Silva');
        $this->get('/core/users?department='.Department::where('code', 'IT')->sole()->id)->assertSee('Head Office Technician')->assertDontSee('Kamal Silva');
        $this->get("/core/users?role={$this->roleId('store-keeper')}")->assertSee('Kandy Store Keeper')->assertDontSee('Kandy Manager');
        $this->get('/core/users?status=pending')->assertSee('New Employee')->assertDontSee('Kamal Silva');
        $this->get('/core/users?status=inactive')->assertDontSee('New Employee');
    }

    public function test_user_is_deactivated_and_activated_but_never_deleted(): void
    {
        $user = $this->user('employee');
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'x', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->patch("/core/users/{$user->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseMissing('sessions', ['id' => 'x']);

        $this->patch("/core/users/{$user->id}/status", ['is_active' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->is_active);
        $this->delete("/core/users/{$user->id}")->assertMethodNotAllowed();
    }

    public function test_nobody_deactivates_themselves_or_the_last_administrator(): void
    {
        $this->patch("/core/users/{$this->admin->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');

        // A second person with every permission, but without the administrator role.
        $role = Role::create(['name' => 'Everything', 'slug' => 'everything']);
        $role->permissions()->sync(Permission::pluck('id'));
        $this->actingAs($other = $this->userWithRole('everything'));
        $this->patch("/core/users/{$this->admin->id}/status", ['is_active' => 0])->assertSessionHasErrors('status');
        $this->put("/core/users/{$this->admin->id}/roles", ['roles' => []])->assertSessionHasErrors('status');
        $this->assertTrue($this->admin->fresh()->is_active);
        $this->assertTrue($this->admin->fresh()->hasRole('administrator'));

        // With another active administrator it is allowed.
        $other->roles()->attach($this->roleId('administrator'));
        $this->patch("/core/users/{$this->admin->id}/status", ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($this->admin->fresh()->is_active);
    }

    public function test_admin_resets_a_password(): void
    {
        $user = $this->user('employee');
        $url = "/core/users/{$user->id}/password";
        $this->get($url)->assertOk();
        $this->put($url, ['password' => 'weak', 'password_confirmation' => 'weak'])->assertSessionHasErrors('password');
        $this->put($url, ['password' => 'brand-new-22', 'password_confirmation' => 'brand-new-22'])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('brand-new-22', $user->fresh()->password));
        $log = AuditLog::where('action', 'user.password_reset')->sole();
        $this->assertNull($log->new_values);
        $this->put("/core/users/{$this->admin->id}/password", ['password' => 'brand-new-22', 'password_confirmation' => 'brand-new-22'])->assertForbidden();
    }

    public function test_roles_are_assigned_but_not_to_yourself(): void
    {
        $user = $this->user('employee');
        $this->get("/core/users/{$user->id}/roles")->assertOk();
        $this->put("/core/users/{$user->id}/roles", ['roles' => [$this->roleId('technician')]])->assertSessionHasNoErrors();
        $this->assertSame(['technician'], $user->roles()->pluck('slug')->all());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.roles_changed', 'auditable_id' => $user->id]);

        $this->put("/core/users/{$this->admin->id}/roles", ['roles' => []])->assertForbidden();
    }

    public function test_a_smaller_role_cannot_reach_more_access_through_others(): void
    {
        $this->actingAs($desk = $this->helpDesk());

        // Not themselves, not the administrator, not a role with more permissions than their own.
        $this->put("/core/users/{$desk->id}/roles", ['roles' => [$this->roleId('administrator')]])->assertForbidden();
        $this->put("/core/users/{$this->admin->id}/password", ['password' => 'brand-new-22', 'password_confirmation' => 'brand-new-22'])->assertForbidden();
        $this->get("/core/users/{$this->admin->id}/edit")->assertForbidden();
        $this->patch("/core/users/{$this->admin->id}/status", ['is_active' => 0])->assertForbidden();
        $this->post('/core/users', $this->data(['roles' => [$this->roleId('administrator')]]))->assertSessionHasErrors('roles.0');
        $this->assertDatabaseMissing('users', ['email' => 'nimal@aaib.test']);

        $pending = $this->user('new.employee');
        $this->post("/core/users/{$pending->id}/approve", ['office_id' => $desk->office_id ?? 1, 'roles' => [$this->roleId('administrator')]])
            ->assertSessionHasErrors('roles.0');
    }

    public function test_office_manager_can_only_view(): void
    {
        $this->actingAs($this->user('manager'));
        $id = $this->user('employee')->id;

        $this->get('/core/users')->assertOk()->assertSee('Head Office Employee')->assertDontSee('Add user')
            ->assertDontSee('Reset password')->assertDontSee('waiting for approval.');

        foreach (['create', "$id/edit", "$id/password", "$id/roles", "$id/approve"] as $path) {
            $this->get("/core/users/$path")->assertForbidden();
        }

        $this->post('/core/users')->assertForbidden();
        $this->put("/core/users/$id")->assertForbidden();
        $this->put("/core/users/$id/roles")->assertForbidden();
        $this->patch("/core/users/$id/status", ['is_active' => 0])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public static function roles(): array
    {
        // Role => the route names it may open.
        $tickets = ['ticketing.tickets', 'ticketing.comments', 'ticketing.attachments'];

        return [
            'office manager' => ['office-manager', [
                'core.users', 'core.offices', 'core.departments', 'core.approvals',
                'inventory.items', 'inventory.categories', 'inventory.stock', 'inventory.transfers',
                'inventory.assets', 'inventory.reports', 'inventory.stock-requests',
                ...$tickets, 'ticketing.maintenance', 'ticketing.reports',
            ]],
            'store keeper' => ['store-keeper', [
                'core.approvals',
                'inventory.items', 'inventory.categories', 'inventory.stock', 'inventory.transfers',
                'inventory.assets', 'inventory.qr-codes', 'inventory.reports', 'inventory.stock-requests',
                ...$tickets,
            ]],
            'technician' => ['technician', [
                'inventory.items', 'inventory.assets', 'inventory.qr-codes', 'inventory.stock-requests',
                ...$tickets, 'ticketing.maintenance', 'ticketing.reports',
            ]],
            'employee' => ['employee', ['inventory.stock-requests', ...$tickets]],
        ];
    }

    #[DataProvider('roles')]
    public function test_role_sees_and_opens_only_its_own_pages(string $role, array $allowed): void
    {
        $this->actingAs($this->userWithRole($role));
        $dashboard = $this->get('/dashboard')->assertOk();

        foreach ($this->menuRoutes() as $route) {
            $url = route($route);

            if (in_array(substr($route, 0, -strlen('.index')), $allowed, true)) {
                $dashboard->assertSee('href="'.$url.'"', false);
                $this->get($url)->assertOk();
            } else {
                $dashboard->assertDontSee('href="'.$url.'"', false);
                $this->get($url)->assertForbidden();
            }
        }
    }

    public function test_seeded_admin_can_open_every_page(): void
    {
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());

        foreach ($this->menuRoutes() as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_guest_is_sent_to_login_from_every_page(): void
    {
        foreach ($this->menuRoutes() as $route) {
            $this->get(route($route))->assertRedirect('/login');
        }
    }

    public function test_user_without_a_role_has_no_module_access(): void
    {
        $this->actingAs(User::factory()->create())->get('/ticketing/tickets')->assertForbidden();
    }

    public function test_seeding_again_keeps_passwords_and_role_changes(): void
    {
        $admin = User::where('email', config('aaib.admin.email'))->sole();
        $admin->update(['password' => 'changed-password']);
        $permission = Permission::where('name', 'tickets.view')->sole();
        $permission->roles()->detach();

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(password_verify('changed-password', $admin->fresh()->password));
        $this->assertSame(['administrator'], $permission->roles()->pluck('slug')->all());
        $this->assertSame(1, User::count());
    }

    private function menuRoutes(): array
    {
        return collect(config('menu'))->pluck('items')->collapse()->pluck('route')->all();
    }
}

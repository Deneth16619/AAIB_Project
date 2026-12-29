<?php

namespace Tests\Feature\Core;

use App\Enums\LoginStatus;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\CoreDashboard;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
    }

    private function user(string $name): User
    {
        return User::where('email', "$name@aaib.test")->sole();
    }

    private function totals(string $name): array
    {
        return collect(app(CoreDashboard::class)->for($this->user($name))['totals'])->pluck('count', 'label')->all();
    }

    public function test_each_role_sees_only_its_own_numbers(): void
    {
        $this->assertSame([
            'Active users' => 7, 'Active offices' => 6, 'Pending registrations' => 2, 'Waiting for my decision' => 2, 'My open requests' => 0,
        ], $this->totals('admin'));
        $this->assertSame([
            'Active users' => 7, 'Active offices' => 6, 'Waiting for my decision' => 1, 'My open requests' => 0,
        ], $this->totals('manager'));
        $this->assertSame(['My open requests' => 1], $this->totals('storekeeper'));
        $this->assertSame([], $this->totals('employee'));
    }

    public function test_logs_are_shown_only_to_administrators(): void
    {
        LoginHistory::create(['email' => 'hacker@example.test', 'status' => LoginStatus::Failed, 'attempted_at' => now()]);
        LoginHistory::create(['email' => 'long.ago@example.test', 'status' => LoginStatus::Failed, 'attempted_at' => now()->subDays(8)]);

        $this->actingAs($this->user('admin'))->get('/dashboard')->assertOk()
            ->assertSee('Recent activity')->assertSee('approval.rejected')
            ->assertSee('hacker@example.test')->assertDontSee('long.ago@example.test');

        foreach (['manager', 'storekeeper', 'technician', 'employee'] as $name) {
            $this->actingAs($this->user($name))->get('/dashboard')->assertOk()
                ->assertDontSee('Recent activity')->assertDontSee('hacker@example.test')->assertDontSee('Pending registrations');
        }
    }

    public function test_no_placeholder_page_is_left_in_the_core_menu(): void
    {
        $this->actingAs($this->user('admin'));

        foreach (config('menu.core.items') as $item) {
            $this->get(route($item['route']))->assertOk()->assertViewIs($item['route']);
            $this->assertStringNotContainsString('x-placeholder', file_get_contents(view()->getFinder()->find($item['route'])));
        }
    }
}

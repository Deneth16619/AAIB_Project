<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingTest extends TestCase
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

    private function data(array $changes = []): array
    {
        return $changes + [
            'organization_name' => 'Lanka Insurance', 'contact_email' => 'help@aaib.test', 'contact_phone' => '011 222 3333',
            'contact_address' => 'Colombo 03', 'date_format' => 'd/m/Y', 'registration_open' => '1',
        ];
    }

    public function test_saved_settings_are_used_in_the_app(): void
    {
        $this->actingAs($this->user('admin'));
        $this->get('/core/settings')->assertOk()->assertSee('AAIB');
        $this->put('/core/settings', $this->data())->assertSessionHasNoErrors();

        $this->assertSame('05/03/2026 14:30', Settings::dateTime(now()->setDateTime(2026, 3, 5, 14, 30)));
        $this->get('/core/audit-logs')->assertSee('Lanka Insurance')->assertSee(now()->format('d/m/Y'));
        $log = AuditLog::where('action', 'settings.updated')->sole();
        $this->assertSame('AAIB', $log->old_values['organization_name']);
        $this->assertArrayNotHasKey('registration_open', $log->new_values);

        $this->post('/logout');
        $this->get('/login')->assertSee('Lanka Insurance')->assertSee('help@aaib.test')->assertSee('Colombo 03');
    }

    public function test_registration_can_be_closed(): void
    {
        Settings::save(['registration_open' => '0']);

        $this->get('/login')->assertOk()->assertDontSee('Create an account');
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }

    public function test_settings_are_validated_and_unknown_keys_are_ignored(): void
    {
        $this->actingAs($this->user('admin'));
        $this->put('/core/settings', $this->data(['organization_name' => '', 'contact_email' => 'x', 'date_format' => 'U', 'registration_open' => '5']))
            ->assertSessionHasErrors(['organization_name', 'contact_email', 'date_format', 'registration_open']);

        $this->put('/core/settings', $this->data(['app_key' => 'x']))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('system_settings', ['key' => 'app_key']);
    }

    public function test_other_stored_settings_and_env_values_are_not_shown(): void
    {
        SystemSetting::create(['key' => 'mail_password', 'value' => 'do-not-show']);
        $this->actingAs($this->user('admin'))->get('/core/settings')
            ->assertDontSee('do-not-show')->assertDontSee(config('app.key'));
    }

    public function test_only_administrators_open_settings(): void
    {
        $this->actingAs($this->user('manager'))->get('/core/settings')->assertForbidden();
        $this->put('/core/settings', $this->data())->assertForbidden();
    }
}

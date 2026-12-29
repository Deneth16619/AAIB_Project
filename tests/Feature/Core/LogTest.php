<?php

namespace Tests\Feature\Core;

use App\Enums\LoginStatus;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogTest extends TestCase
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

    private function log(string $action, ?User $user, string $date, ?array $new = null): void
    {
        $log = new AuditLog(['action' => $action, 'user_id' => $user?->id, 'new_values' => $new, 'ip_address' => "ip-of-$action"]);
        $log->forceFill(['created_at' => $date])->save();
    }

    public function test_audit_logs_are_filtered_and_secrets_are_hidden(): void
    {
        $this->log('test.old', $this->user('manager'), '2026-01-10 23:30:00', ['name' => 'Old thing', 'api_token' => 'abc-secret', 'on' => true]);
        $this->log('test.new', $this->user('employee'), '2026-01-11 00:10:00');
        $this->actingAs($this->user('admin'));

        // Look for the IP address: the action names are also in the filter list.
        $this->get('/core/audit-logs')->assertOk()->assertSee('ip-of-test.old')->assertSee('Old thing')->assertDontSee('abc-secret');
        $this->get('/core/audit-logs?action=test.new')->assertSee('ip-of-test.new')->assertDontSee('ip-of-test.old');
        $this->get("/core/audit-logs?user={$this->user('manager')->id}")->assertSee('ip-of-test.old')->assertDontSee('ip-of-test.new');
        $this->get('/core/audit-logs?from=2026-01-10&to=2026-01-10')->assertSee('ip-of-test.old')->assertDontSee('ip-of-test.new');
        $this->get('/core/audit-logs?from=2026-01-11')->assertSee('ip-of-test.new')->assertDontSee('ip-of-test.old');
        $this->get('/core/audit-logs?from=yesterday')->assertSessionHasErrors('from');
    }

    public function test_login_history_is_filtered(): void
    {
        foreach (['manager' => LoginStatus::Success, 'unknown' => LoginStatus::Failed] as $name => $status) {
            LoginHistory::create([
                'user_id' => User::where('email', "$name@aaib.test")->value('id'), 'email' => "$name@aaib.test",
                'status' => $status, 'attempted_at' => $name === 'manager' ? '2026-01-10 09:00:00' : '2026-01-12 09:00:00',
            ]);
        }

        $this->actingAs($this->user('admin'));
        $this->get('/core/login-history')->assertOk()->assertSee('manager@aaib.test')->assertSee('unknown@aaib.test');
        $this->get('/core/login-history?result=failed')->assertSee('unknown@aaib.test')->assertDontSee('manager@aaib.test');
        $this->get('/core/login-history?q=Office+Manager')->assertSee('manager@aaib.test')->assertDontSee('unknown@aaib.test');
        $this->get('/core/login-history?to=2026-01-10')->assertSee('manager@aaib.test')->assertDontSee('unknown@aaib.test');
    }

    public function test_logs_are_read_only_and_for_administrators(): void
    {
        $this->actingAs($this->user('admin'));

        foreach (['/core/audit-logs', '/core/login-history'] as $url) {
            $this->post($url)->assertMethodNotAllowed();
            $this->delete($url)->assertMethodNotAllowed();
            $this->delete("$url/1")->assertNotFound();
        }

        $this->actingAs($this->user('manager'));
        $this->get('/core/audit-logs')->assertForbidden();
        $this->get('/core/login-history')->assertForbidden();
    }
}

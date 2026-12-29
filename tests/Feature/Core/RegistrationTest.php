<?php

namespace Tests\Feature\Core;

use App\Enums\RegistrationStatus;
use App\Models\AuditLog;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'my-password-9';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->seed(CoreSampleSeeder::class);
    }

    private function register(array $changes = [])
    {
        return $this->post('/register', $changes + [
            'name' => 'Sunil Fernando', 'email' => 'Sunil@aaib.test', 'phone' => '071 555 1234',
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ]);
    }

    private function login()
    {
        return $this->post('/login', ['email' => 'sunil@aaib.test', 'password' => self::PASSWORD]);
    }

    private function sunil(): User
    {
        return User::where('email', 'sunil@aaib.test')->sole();
    }

    private function approval(array $changes = []): array
    {
        return $changes + [
            'office_id' => Office::where('code', 'KDY')->sole()->id,
            'roles' => [Role::where('slug', 'employee')->sole()->id],
        ];
    }

    public function test_person_registers_is_approved_and_logs_in(): void
    {
        $this->get('/login')->assertSee('Create an account');
        $this->get('/register')->assertOk();
        // Extra fields must not give access.
        $this->register(['is_active' => 1, 'registration_status' => 'approved', 'roles' => [1], 'office_id' => 1])->assertRedirect('/login');
        $this->assertGuest();
        $this->assertFalse($this->sunil()->is_active);
        $this->assertNull($this->sunil()->office_id);
        $this->assertSame(RegistrationStatus::Pending, $this->sunil()->registration_status);
        $this->assertCount(0, $this->sunil()->roles);
        $this->assertStringNotContainsString(self::PASSWORD, AuditLog::all()->toJson());

        $this->login()->assertSessionHasErrors(['email' => 'This account is waiting for approval by an administrator.']);
        $this->assertGuest();

        $url = "/core/users/{$this->sunil()->id}";
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
        $this->get('/core/users')->assertSee('3 registrations waiting for approval.');
        $this->get("$url/approve")->assertOk()->assertSee('Sunil Fernando');
        $this->patch("$url/status", ['is_active' => 1])->assertSessionHasErrors('status');
        $this->post("$url/approve", $this->approval(['roles' => []]))->assertSessionHasErrors('roles');
        $this->post("$url/approve", ['roles' => $this->approval()['roles']])->assertSessionHasErrors('office_id');
        $this->assertFalse($this->sunil()->is_active);
        $this->post("$url/approve", $this->approval())->assertSessionHasNoErrors();
        $this->post("$url/approve", $this->approval())->assertSessionHasErrors('status');

        $this->post('/logout');
        $this->login()->assertRedirect('/dashboard');
        $this->assertTrue($this->sunil()->hasRole('employee'));
    }

    public function test_rejected_person_cannot_log_in_but_is_kept(): void
    {
        $this->register();
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
        $this->post("/core/users/{$this->sunil()->id}/reject")->assertSessionHasNoErrors();
        $this->assertSame(RegistrationStatus::Rejected, $this->sunil()->registration_status);
        $this->post('/logout');
        $this->login()->assertSessionHasErrors('email');
    }

    public function test_registration_is_validated(): void
    {
        $this->register(['email' => 'employee@aaib.test'])->assertSessionHasErrors('email');
        $this->register(['password_confirmation' => 'other-pass-1'])->assertSessionHasErrors('password');
        $this->register(['password' => 'onlyletters', 'password_confirmation' => 'onlyletters'])->assertSessionHasErrors('password');
        $this->register(['name' => ''])->assertSessionHasErrors('name');
        $this->assertDatabaseMissing('users', ['email' => 'sunil@aaib.test']);
    }

    public function test_repeated_registrations_are_blocked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->register(['email' => 'not-an-email'])->assertSessionHasErrors('email');
        }

        $this->register()->assertTooManyRequests();
        $this->assertDatabaseMissing('users', ['email' => 'sunil@aaib.test']);
    }

    public function test_an_existing_user_cannot_be_approved_again(): void
    {
        $this->actingAs(User::where('email', config('aaib.admin.email'))->sole());
        $id = User::where('email', 'employee@aaib.test')->sole()->id;

        $this->get("/core/users/$id/approve")->assertNotFound();
        $this->post("/core/users/$id/approve", $this->approval())->assertSessionHasErrors('status');
    }
}

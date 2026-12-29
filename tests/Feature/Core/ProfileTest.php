<?php

namespace Tests\Feature\Core;

use App\Models\AuditLog;
use App\Models\User;
use Database\Seeders\Core\CoreSampleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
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

    public function test_every_role_edits_only_its_own_details(): void
    {
        foreach (['admin', 'manager', 'storekeeper', 'technician', 'employee'] as $name) {
            $this->actingAs($this->user($name))->get('/core/profile')->assertOk();
        }

        $employee = $this->user('employee');
        $this->put('/core/profile', [
            'name' => 'New Name', 'phone' => '077 111 2222',
            // These must be ignored.
            'email' => 'other@aaib.test', 'office_id' => null, 'is_active' => 0, 'employee_no' => 'X', 'roles' => [1],
        ])->assertSessionHasNoErrors();

        $after = $employee->fresh();
        $this->assertSame(['New Name', '077 111 2222'], [$after->name, $after->phone]);
        $this->assertSame([$employee->email, $employee->office_id, true, null], [$after->email, $after->office_id, $after->is_active, $after->employee_no]);
        $this->assertSame(['employee'], $after->roles->pluck('slug')->all());
        $this->put('/core/profile', ['name' => '', 'phone' => 'abc'])->assertSessionHasErrors(['name', 'phone']);
        $this->get('/dashboard')->assertSee(route('core.profile.edit'));
    }

    public function test_password_is_changed_with_the_current_password_only(): void
    {
        $user = $this->user('employee');
        $user->update(['password' => 'old-password-1']);
        $this->actingAs($user);
        $new = ['password' => 'new-password-2', 'password_confirmation' => 'new-password-2'];

        $this->put('/core/profile/password', $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $same = ['password' => 'old-password-1', 'password_confirmation' => 'old-password-1'];
        $this->put('/core/profile/password', $same + ['current_password' => 'old-password-1'])->assertSessionHasErrors('password');

        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        config(['session.driver' => 'database']);
        $this->put('/core/profile/password', $new + ['current_password' => 'old-password-1'])->assertRedirect('/core/profile');
        $this->assertTrue(Hash::check('new-password-2', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);

        $log = AuditLog::where('action', 'user.password_changed')->sole();
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
    }

    public function test_guessing_the_current_password_is_limited(): void
    {
        $this->actingAs($this->user('employee'));

        for ($i = 0; $i < 6; $i++) {
            $this->put('/core/profile/password', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        }

        $this->put('/core/profile/password', ['current_password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_guest_and_user_without_a_role_are_refused(): void
    {
        $this->get('/core/profile')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/core/profile')->assertForbidden();
    }
}

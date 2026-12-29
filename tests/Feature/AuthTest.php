<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_sends_guests_to_login_and_users_to_dashboard(): void
    {
        $this->followingRedirects()->get('/')->assertOk()->assertViewIs('auth.login');
        $this->actingAs(User::factory()->create())
            ->followingRedirects()->get('/')->assertOk()->assertViewIs('dashboard');
    }

    public function test_user_can_log_in_and_out_and_both_are_recorded(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_history', ['user_id' => $user->id, 'status' => 'success', 'logged_out_at' => null]);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotNull($user->loginHistory()->sole()->logged_out_at);
    }

    public function test_wrong_password_and_unknown_email_are_recorded(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'nobody@aaib.test', 'password' => 'wrong'])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('login_history', ['user_id' => $user->id, 'status' => 'failed']);
        $this->assertDatabaseHas('login_history', ['user_id' => null, 'email' => 'nobody@aaib.test', 'status' => 'failed']);
    }

    public function test_login_is_locked_after_five_failures(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('login_history', ['user_id' => $user->id, 'status' => 'locked']);
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertDatabaseHas('login_history', ['user_id' => $user->id, 'status' => 'inactive']);
    }

    public function test_user_deactivated_while_logged_in_is_signed_out(): void
    {
        $this->actingAs(User::factory()->create(['is_active' => false]))
            ->get('/dashboard')->assertRedirect('/login');
        $this->assertGuest();
    }
}

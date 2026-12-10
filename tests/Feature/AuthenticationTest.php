<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login_from_the_dashboard(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_an_authenticated_user_can_open_the_dashboard(): void
    {
        $this->withoutVite();

        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk();
    }

    public function test_a_user_can_log_in_with_valid_credentials(): void
    {
        $user = User::factory()->create();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_user_cannot_log_in_with_an_invalid_password(): void
    {
        $user = User::factory()->create();

        $this->from('/login')->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_user_can_log_out_and_lose_access_to_the_dashboard(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->create());

        $dashboard = $this->get('/dashboard')->assertOk()->inertiaPage();
        $this->assertTrue($dashboard['encryptHistory'] ?? false);
        $this->post('/logout', [], ['X-Inertia' => 'true'])->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $login = $this->withCookie(config('session.cookie'), session()->getId())
            ->get('/login')->assertOk()->inertiaPage();
        $this->assertTrue($login['clearHistory'] ?? false);
    }

    public function test_a_new_user_can_register_and_become_authenticated(): void
    {
        $email = 'new-user@example.test';

        $this->post('/register', [
            'name' => 'New User',
            'email' => $email,
            'password' => 'test-password',
            'password_confirmation' => 'test-password',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => $email]);
        $this->assertAuthenticatedAs(User::where('email', $email)->firstOrFail());
    }
}

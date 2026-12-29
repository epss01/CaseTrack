<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get('/login')->assertOk()->assertSee('Username')
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('name="remember"', false)
            ->assertSee(route('register'), false)
            ->assertSee('Contact your administrator to reset it.')
            ->assertDontSee('/password/reset');
    }

    public function test_login_ignores_forged_remember_me_input(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'password' => 'password', 'remember_token' => null]);

        $response = $this->post('/login', [
            'username' => 'jdelacruz',
            'password' => 'password',
            'remember' => '1',
        ]);

        $response->assertRedirect('/home');
        $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
        $this->assertNull($user->fresh()->remember_token);
    }

    public function test_failed_sign_in_preserves_username_and_associates_the_error_with_its_field(): void
    {
        $this->from('/login')->post('/login', ['username' => 'ui-test', 'password' => 'incorrect'])
            ->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->get('/login')->assertOk()
            ->assertSee('value="ui-test"', false)
            ->assertSee('aria-describedby="username-error"', false)
            ->assertSee('id="username-error"', false)
            ->assertDontSee('value="incorrect"', false);
    }

    public function test_users_can_authenticate_with_their_username(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        $response = $this->post('/login', [
            'username' => 'jdelacruz',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect('/home');
    }

    public function test_users_cannot_authenticate_with_an_invalid_password(): void
    {
        User::factory()->create(['username' => 'jdelacruz']);

        $this->post('/login', [
            'username' => 'jdelacruz',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_a_successful_login_is_audited(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password'])
            ->assertRedirect('/home');

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'target_user_id' => null,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_LOGIN,
        ]);
    }

    public function test_a_failed_login_writes_no_audit_entry(): void
    {
        User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password'])
            ->assertSessionHasErrors('username');

        $this->assertSame(0, AuditLog::count());
    }

    public function test_a_remembered_session_resuming_without_a_form_login_is_audited(): void
    {
        $user = User::factory()->create();
        $user->setRememberToken($token = Str::random(60));
        $user->save();

        $recaller = $user->id.'|'.$token.'|'.$user->getAuthPassword();

        $this->withCookie(Auth::guard('web')->getRecallerName(), $recaller)
            ->get('/home')
            ->assertOk();

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'action_performed' => AuditLog::ACTION_LOGIN,
        ]);
    }

    public function test_users_can_register_but_land_pending_approval(): void
    {
        $role = Role::firstOrCreate(['role_name' => Role::INVESTIGATOR]);

        $response = $this->post('/register', [
            'username' => 'jdelacruz',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'office_region' => 'CHR Region VIII',
            'role_id' => $role->id,
            'password' => 'Secret-Password1!',
            'password_confirmation' => 'Secret-Password1!',
        ]);

        $response->assertRedirect('/login');
        $this->assertGuest();

        $user = User::where('username', 'jdelacruz')->firstOrFail();

        $this->assertSame('Juan Dela Cruz', $user->full_name);
        $this->assertSame(Role::INVESTIGATOR, $user->role->role_name);
        $this->assertSame(User::REGISTRATION_PENDING, $user->registration_status);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'target_user_id' => $user->id,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_ACCOUNT_CREATED,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_LOGIN]);
    }

    public function test_registration_cannot_select_the_admin_role(): void
    {
        $admin = Role::firstOrCreate(['role_name' => Role::ADMIN]);

        $this->post('/register', [
            'username' => 'jdelacruz',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'office_region' => 'CHR Region VIII',
            'role_id' => $admin->id,
            'password' => 'Secret-Password1!',
            'password_confirmation' => 'Secret-Password1!',
        ])->assertSessionHasErrors('role_id');

        $this->assertGuest();
        $this->assertNull(User::where('username', 'jdelacruz')->first());
    }

    public function test_registration_requires_a_unique_username(): void
    {
        User::factory()->create(['username' => 'jdelacruz']);
        $role = Role::firstOrCreate(['role_name' => Role::INVESTIGATOR]);

        $this->post('/register', [
            'username' => 'jdelacruz',
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'office_region' => 'CHR Region VIII',
            'role_id' => $role->id,
            'password' => 'Secret-Password1!',
            'password_confirmation' => 'Secret-Password1!',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_authenticated_users_can_reach_the_dashboard_and_log_out(): void
    {
        $user = User::factory()->create(['first_name' => 'Juan', 'last_name' => 'Dela Cruz']);

        $this->actingAs($user)->get('/home')->assertOk()->assertSee('Juan Dela Cruz');

        $this->actingAs($user)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_email_based_password_reset_and_confirm_routes_are_not_registered(): void
    {
        $this->get('/password/reset')->assertNotFound();
        $this->get('/email/verify')->assertNotFound();
        $this->get('/password/confirm')->assertNotFound();
        $this->post('/password/confirm', ['password' => 'password'])->assertNotFound();
    }

    public function test_repeated_failed_logins_are_locked_out(): void
    {
        $this->freezeTime();

        User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password'])
                ->assertSessionHasErrors('username');
        }

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password'])
            ->assertStatus(302)
            ->assertSessionHasErrors('username');

        $this->assertGuest();

        $this->travel(179)->seconds();

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();

        $this->travel(2)->seconds();

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password'])
            ->assertRedirect('/home');

        $this->assertAuthenticated();
    }

    public function test_a_lockout_on_one_username_does_not_block_another(): void
    {
        User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);
        User::factory()->create(['username' => 'mreyes', 'password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password']);
        }

        $response = $this->post('/login', ['username' => 'mreyes', 'password' => 'password']);

        $response->assertRedirect('/home');
        $this->assertAuthenticatedAs(User::where('username', 'mreyes')->first());
    }

    public function test_a_successful_login_clears_prior_failed_attempts(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password']);
        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password']);

        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password'])
            ->assertRedirect('/home');

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_lockout_against_a_real_account_is_audited(): void
    {
        $user = User::factory()->create(['username' => 'jdelacruz', 'password' => 'password']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'jdelacruz', 'password' => 'wrong-password']);
        }
        $this->post('/login', ['username' => 'jdelacruz', 'password' => 'password']);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'target_user_id' => null,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_LOGIN_LOCKOUT,
        ]);
    }

    public function test_a_lockout_against_an_unknown_username_writes_no_audit_entry(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'nonexistent', 'password' => 'wrong-password']);
        }
        $this->post('/login', ['username' => 'nonexistent', 'password' => 'wrong-password']);

        $this->assertDatabaseMissing('audit_logs', ['action_performed' => AuditLog::ACTION_LOGIN_LOCKOUT]);
    }

    public function test_password_spraying_across_distinct_usernames_triggers_per_ip_throttle(): void
    {
        $this->freezeTime();

        $victim = User::factory()->create(['username' => 'spraytarget', 'password' => 'password']);

        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['username' => "user{$i}", 'password' => 'wrong-password'])
                ->assertSessionHasErrors('username');
        }

        // Even with valid credentials on an untouched account, the IP is throttled and audited as a lockout.
        $this->post('/login', ['username' => $victim->username, 'password' => 'password'])
            ->assertStatus(302)
            ->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $victim->id,
            'action_performed' => AuditLog::ACTION_LOGIN_LOCKOUT,
        ]);

        $this->travel(181)->seconds();

        $this->post('/login', ['username' => $victim->username, 'password' => 'password'])
            ->assertRedirect('/home');
        $this->assertAuthenticatedAs($victim);
    }
}

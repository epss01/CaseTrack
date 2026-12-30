<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityHeadersAndPasswordLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_headers_are_applied_to_pages_health_redirects_errors_and_exports(): void
    {
        $investigator = User::factory()->investigator()->create();
        $otherInvestigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();
        Route::get('/synthetic-security-500', fn () => abort(500));

        $responses = [
            $this->get('/login')->assertOk(),
            $this->get('/up')->assertOk(),
            $this->get('/cases')->assertRedirect(route('login')),
            $this->get('/missing-security-route')->assertNotFound(),
            $this->get('/synthetic-security-500')->assertStatus(500),
            $this->actingAs($otherInvestigator)->get(route('cases.show', $case))->assertForbidden(),
            $this->actingAs($investigator)->get('/home')->assertOk(),
            $this->actingAs($investigator)->get(route('reports.export'))->assertOk(),
        ];

        foreach ($responses as $response) {
            $response->assertHeader('X-Frame-Options', 'DENY');
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('Referrer-Policy', 'no-referrer');
            $this->assertStringContainsString('camera=()', (string) $response->headers->get('Permissions-Policy'));
            $csp = (string) $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $csp);
            $this->assertStringContainsString("script-src 'self';", $csp);
            $this->assertStringContainsString("frame-ancestors 'none'", $csp);
            $this->assertStringContainsString("object-src 'none'", $csp);
            $this->assertStringContainsString("form-action 'self'", $csp);
            $response->assertHeaderMissing('Strict-Transport-Security');
        }
    }

    public function test_hsts_header_is_emitted_only_over_https(): void
    {
        $this->get('https://localhost/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_deactivation_and_role_change_revoke_db_sessions_and_rotate_remember_token(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->investigator()->create(['remember_token' => 'token-before-deactivate']);
        $supervisorRole = Role::firstOrCreate(['role_name' => Role::SUPERVISOR]);

        DB::table('sessions')->insert([
            'id' => 'deactivate-session',
            'user_id' => $target->id,
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.active', $target), ['is_active' => false])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'deactivate-session']);
        $tokenAfterDeactivate = $target->fresh()->remember_token;
        $this->assertNotSame('token-before-deactivate', $tokenAfterDeactivate);

        $this->actingAs($admin)
            ->put(route('admin.users.active', $target), ['is_active' => true])
            ->assertRedirect(route('admin.users.index'));

        DB::table('sessions')->insert([
            'id' => 'role-change-session',
            'user_id' => $target->id,
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        $this->actingAs($admin)
            ->put(route('admin.users.role', $target), ['role_id' => $supervisorRole->id])
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('sessions', ['id' => 'role-change-session']);
        $this->assertNotSame($tokenAfterDeactivate, $target->fresh()->remember_token);
    }

    public function test_admin_reset_and_cli_rotation_enforce_forced_password_change(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->investigator()->create(['username' => 'forceduser', 'password' => 'Initial-Pass1!']);

        $this->actingAs($admin)
            ->put(route('admin.users.password', $user), [
                'password' => 'Temp-Reset1!',
                'password_confirmation' => 'Temp-Reset1!',
            ])
            ->assertRedirect(route('admin.users.index'));

        $user->refresh();
        $this->assertTrue($user->must_change_password);

        // Mass assignment cannot clear must_change_password.
        $user->fill(['must_change_password' => false]);
        $this->assertTrue($user->must_change_password);

        // User is redirected from app routes until password is changed, but can view /password/change and logout.
        $this->actingAs($user->fresh())
            ->get('/home')
            ->assertRedirect(route('password.change.edit'));

        $this->actingAs($user->fresh())
            ->get('/cases')
            ->assertRedirect(route('password.change.edit'));

        $this->actingAs($user->fresh())
            ->get(route('password.change.edit'))
            ->assertOk()
            ->assertSee('Password change required before accessing other pages.');

        // Reusing the current temporary password is rejected.
        $this->actingAs($user->fresh())
            ->put(route('password.change.update'), [
                'current_password' => 'Temp-Reset1!',
                'password' => 'Temp-Reset1!',
                'password_confirmation' => 'Temp-Reset1!',
            ])
            ->assertSessionHasErrors('password');

        // A multi-byte Unicode password under 72 characters but over 72 UTF-8 bytes is rejected.
        $overBcryptBytes = str_repeat('Ññ', 19).'1!';
        $this->assertLessThan(72, mb_strlen($overBcryptBytes, 'UTF-8'));
        $this->assertGreaterThan(72, strlen($overBcryptBytes));
        $this->actingAs($user->fresh())
            ->put(route('password.change.update'), [
                'current_password' => 'Temp-Reset1!',
                'password' => $overBcryptBytes,
                'password_confirmation' => $overBcryptBytes,
            ])
            ->assertSessionHasErrors('password');

        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $user->id,
            'payload' => 'x',
            'last_activity' => time(),
        ]);

        // Valid change clears must_change_password, revokes other sessions, and audits PASSWORD_CHANGED.
        $this->actingAs($user->fresh())
            ->put(route('password.change.update'), [
                'current_password' => 'Temp-Reset1!',
                'password' => 'Personal-New2@',
                'password_confirmation' => 'Personal-New2@',
            ])
            ->assertRedirect(route('home'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('Personal-New2@', $user->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'target_user_id' => null,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_PASSWORD_CHANGED,
        ]);

        $this->actingAs($user)->get('/home')->assertOk();

        // CLI users:rotate-password also sets must_change_password = true.
        $this->artisan('users:rotate-password', [
            'username' => [$user->username],
            '--actor' => $admin->username,
        ])->assertSuccessful();

        $this->assertTrue($user->fresh()->must_change_password);

        // A forced user can still log out without being trapped in a redirect loop.
        $this->actingAs($user->fresh())
            ->post('/logout')
            ->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_voluntary_password_change_requires_current_password_and_is_rate_limited(): void
    {
        $supervisor = User::factory()->supervisor()->create(['password' => 'Current-Pass1!']);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($supervisor)
                ->put(route('password.change.update'), [
                    'current_password' => 'Wrong-Pass1!',
                    'password' => 'Better-Pass2@',
                    'password_confirmation' => 'Better-Pass2@',
                ])
                ->assertSessionHasErrors('current_password');
        }

        $this->actingAs($supervisor)
            ->put(route('password.change.update'), [
                'current_password' => 'Current-Pass1!',
                'password' => 'Better-Pass2@',
                'password_confirmation' => 'Better-Pass2@',
            ])
            ->assertStatus(429);
    }

    public function test_session_same_site_defaults_to_strict_and_prod_example_hardens_timeouts(): void
    {
        $original = getenv('SESSION_SAME_SITE');
        $originalEnv = $_ENV['SESSION_SAME_SITE'] ?? null;
        $originalServer = $_SERVER['SESSION_SAME_SITE'] ?? null;

        try {
            putenv('SESSION_SAME_SITE');
            unset($_ENV['SESSION_SAME_SITE'], $_SERVER['SESSION_SAME_SITE']);

            /** @var array<string, mixed> $sessionConfig */
            $sessionConfig = require config_path('session.php');
            $this->assertSame('strict', $sessionConfig['same_site']);
        } finally {
            if ($original !== false) {
                putenv("SESSION_SAME_SITE={$original}");
            }
            if ($originalEnv !== null) {
                $_ENV['SESSION_SAME_SITE'] = $originalEnv;
            }
            if ($originalServer !== null) {
                $_SERVER['SESSION_SAME_SITE'] = $originalServer;
            }
        }

        $prodEnv = (string) file_get_contents(base_path('.env.production.example'));
        $this->assertStringContainsString('SESSION_LIFETIME=30', $prodEnv);
        $this->assertStringContainsString('SESSION_EXPIRE_ON_CLOSE=true', $prodEnv);
        $this->assertStringContainsString('SESSION_SAME_SITE=strict', $prodEnv);
    }
}

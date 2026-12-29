<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class MakeAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    private const PROMPT = 'Password (8-72 chars, upper/lowercase, number, symbol)';

    public function test_it_creates_an_approved_active_admin_and_audits_its_own_creation(): void
    {
        $this->artisan('make:admin')
            ->expectsQuestion('Username', 'newadmin')
            ->expectsQuestion('First name', 'New')
            ->expectsQuestion('Last name', 'Admin')
            ->expectsQuestion(self::PROMPT, 'Secret-Password1!')
            ->expectsQuestion('Confirm password', 'Secret-Password1!')
            ->assertSuccessful();

        $admin = User::where('username', 'newadmin')->firstOrFail();

        $this->assertSame(Role::ADMIN, $admin->role->role_name);
        $this->assertTrue($admin->is_active);
        $this->assertFalse($admin->must_change_password);
        $this->assertSame(User::REGISTRATION_APPROVED, $admin->registration_status);
        $this->assertTrue(Hash::check('Secret-Password1!', $admin->password));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'target_user_id' => $admin->id,
            'case_id' => null,
            'action_performed' => AuditLog::ACTION_ACCOUNT_CREATED,
        ]);
    }

    public function test_it_rejects_a_duplicate_username_and_writes_no_audit_entry(): void
    {
        User::factory()->admin()->create(['username' => 'existing']);

        $this->artisan('make:admin')
            ->expectsQuestion('Username', 'existing')
            ->expectsQuestion('First name', 'New')
            ->expectsQuestion('Last name', 'Admin')
            ->expectsQuestion(self::PROMPT, 'Secret-Password1!')
            ->expectsQuestion('Confirm password', 'Secret-Password1!')
            ->assertFailed();

        $this->assertSame(0, AuditLog::count());
    }

    public function test_it_enforces_shared_password_complexity_and_max_length_rules(): void
    {
        foreach (['secret-password', 'lowercase1!', 'UPPERCASE1!', 'NoSymbol123', str_repeat('Aa1!', 19)] as $weak) {
            $this->artisan('make:admin')
                ->expectsQuestion('Username', 'weakadmin')
                ->expectsQuestion('First name', 'Weak')
                ->expectsQuestion('Last name', 'Admin')
                ->expectsQuestion(self::PROMPT, $weak)
                ->expectsQuestion('Confirm password', $weak)
                ->assertFailed();
        }

        $this->assertSame(0, User::where('username', 'weakadmin')->count());
        $this->assertSame(0, AuditLog::count());
    }
}

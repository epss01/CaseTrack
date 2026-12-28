<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\User;
use App\Support\Backup\BackupStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    public function test_dashboard_counts_approved_accounts_pending_registrations_audit_metadata_and_backup_status_without_touching_cases(): void
    {
        $admin = User::factory()->admin()->create();
        $investigator = User::factory()->investigator()->create();
        User::factory()->create();
        User::factory()->create(['is_active' => false]);
        User::factory()->create(['registration_status' => User::REGISTRATION_REJECTED]);
        $pending = collect(range(1, 6))->map(fn ($day) => User::factory()->create([
            'registration_status' => User::REGISTRATION_PENDING,
            'created_at' => "2026-01-0{$day} 12:00:00",
        ]));

        $case = CaseModel::factory()->assignedTo($investigator)->create();
        AuditLog::record($investigator, $case, AuditLog::ACTION_EDIT, null, 'PRIVATE_CASE_NOTE_SHOULD_NEVER_APPEAR');
        AuditLog::record($admin, null, AuditLog::ACTION_ACCOUNT_ACTIVATED, $investigator);

        DB::enableQueryLog();
        $this->actingAs($admin)->get(route('home'))->assertOk()
            ->assertViewIs('admin.dashboard')
            ->assertViewHas('pendingCount', 6)
            ->assertViewHas('activeCount', 3)
            ->assertViewHas('inactiveCount', 1)
            ->assertViewHas('pending', fn ($queue) => $queue->pluck('id')->all() === $pending->take(5)->pluck('id')->all())
            ->assertViewHas('recentLogs', fn ($logs) => $logs->count() === 2)
            ->assertSee(route('admin.registrations.index'), false)
            ->assertSee(route('admin.audit-logs.index'), false)
            ->assertSee(route('admin.backup-status'), false)
            ->assertSee('Backup status')
            ->assertSee('Status unavailable')
            ->assertSee('Recent audit activity')
            ->assertSee(AuditLog::ACTION_ACCOUNT_ACTIVATED)
            ->assertDontSee('PRIVATE_CASE_NOTE_SHOULD_NEVER_APPEAR')
            ->assertDontSee($case->docket_no)
            ->assertDontSee(route('cases.index'), false);
        $queryLog = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $queries = $queryLog->implode("\n");
        $this->assertDoesNotMatchRegularExpression('/\b(cases|case_timelines)\b/i', $queries);

        $auditQueries = $queryLog->filter(fn (string $sql) => str_contains($sql, 'audit_logs'))->implode("\n");
        $this->assertNotEmpty($auditQueries);
        $this->assertDoesNotMatchRegularExpression('/\b(case_id|notes)\b/i', $auditQueries);
    }

    public function test_signed_backup_status_shows_separate_outcomes_and_explicit_retained_failure_text_with_no_operations(): void
    {
        if (! extension_loaded('sodium')) {
            $this->markTestSkipped('The optional Sodium extension is required for signed status fixtures.');
        }

        $payload = [
            'version' => 1,
            'environment' => 'casetrack-synthetic-20261129',
            'producer' => 'casetrack-operator',
            'sequence' => 1,
            'result_id' => str_repeat('d', 32),
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z', time()),
            'capture' => ['id' => str_repeat('a', 32), 'completed_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 600)],
            'copy' => ['capture_id' => str_repeat('b', 32), 'verified_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 500)],
            'drill' => ['capture_id' => str_repeat('b', 32), 'accepted_at' => gmdate('Y-m-d\TH:i:s\Z', time() - 400)],
            'failure' => ['id' => str_repeat('c', 32), 'at' => gmdate('Y-m-d\TH:i:s\Z', time() - 300), 'code' => 'copy_failed'],
        ];

        $pair = sodium_crypto_sign_keypair();
        $statusFile = tempnam(sys_get_temp_dir(), 'ct-dash-status-');
        $keyFile = tempnam(sys_get_temp_dir(), 'ct-dash-public-');
        $this->temporaryFiles = array_merge($this->temporaryFiles, [$statusFile, $keyFile]);
        file_put_contents($statusFile, BackupStatus::sign($payload, sodium_crypto_sign_secretkey($pair)));
        file_put_contents($keyFile, sodium_crypto_sign_publickey($pair));
        config([
            'backup.status_file' => $statusFile,
            'backup.public_key_file' => $keyFile,
            'backup.environment' => $payload['environment'],
        ]);

        $response = $this->actingAs(User::factory()->admin()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertSee('Current · failure retained')
            ->assertSee('Failure retained · check details')
            ->assertSee($payload['capture']['completed_at'])
            ->assertSee($payload['copy']['verified_at'])
            ->assertSee($payload['drill']['accepted_at'])
            ->assertSee('Copy failed')
            ->assertSee($payload['failure']['at'])
            ->assertDontSee(str_repeat('a', 32));

        $html = $response->getContent();
        $backupSectionStart = strpos($html, 'id="admin-backup-heading"');
        $this->assertNotFalse($backupSectionStart);
        $backupSectionHtml = substr($html, $backupSectionStart);
        $this->assertStringNotContainsString('<form', $backupSectionHtml);
        $this->assertStringNotContainsString('<button', $backupSectionHtml);
    }

    public function test_empty_queue_and_empty_audit_log_are_explained(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('home'))
            ->assertOk()
            ->assertSee('No registrations awaiting review')
            ->assertSee('No audit entries recorded');
    }

    public function test_other_roles_keep_their_own_dashboards(): void
    {
        $this->actingAs(User::factory()->investigator()->create())->get(route('home'))
            ->assertOk()->assertViewIs('dashboard')->assertDontSee('Pending registrations');
        $this->actingAs(User::factory()->supervisor()->create())->get(route('home'))
            ->assertOk()->assertViewIs('supervisor-dashboard')->assertDontSee('Pending registrations');
    }
}

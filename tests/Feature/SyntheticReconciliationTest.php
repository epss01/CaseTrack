<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\SyntheticRecoveryService;
use CaseTrack\Backup\Guard;
use CaseTrack\Backup\SyntheticReconciliation;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

require_once __DIR__.'/../../deployment/SyntheticReconciliation.php';

class SyntheticReconciliationTest extends TestCase
{
    private string $directory;

    private array $profile;

    private string $home;

    private string $capture;

    private array $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(extension_loaded('sodium'), 'Run with per-process Sodium.');
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $pdo = DB::connection()->getPdo();
        DB::extend('recovery_sqlite', function () use ($pdo) {
            // Only the native identity query/config are simulated; transactions and services execute.
            $connection = new class($pdo, 'casetrack_backup_restore', '', ['driver' => 'recovery_sqlite', 'database' => 'casetrack_backup_restore', 'host' => '127.0.0.1', 'port' => 3319, 'username' => 'casetrack_app']) extends SQLiteConnection
            {
                public function getDriverName()
                {
                    return 'mysql';
                }

                public function select($query, $bindings = [], $useReadPdo = true)
                {
                    if ($query === 'SELECT @@port AS port, @@datadir AS datadir') {
                        return [(object) ['port' => 3319, 'datadir' => 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/restore-db/data']];
                    }

                    return parent::select($query, $bindings, $useReadPdo);
                }
            };
            $connection->setEventDispatcher(app('events'));

            return $connection;
        });
        config([
            'database.default' => 'recovery', 'database.connections.recovery' => ['driver' => 'recovery_sqlite'],
            'session.driver' => 'database', 'session.table' => 'sessions', 'session.connection' => null,
            'cache.default' => 'database', 'cache.stores.database.connection' => null,
            'cache.stores.database.table' => 'cache', 'cache.stores.database.lock_connection' => null,
            'cache.stores.database.lock_table' => 'cache_locks', 'queue.default' => 'database',
            'queue.connections.database.connection' => null, 'queue.connections.database.table' => 'jobs',
            'filesystems.default' => 'local',
        ]);
        $this->directory = str_replace('\\', '/', sys_get_temp_dir()).'/ct-reconcile-'.bin2hex(random_bytes(16));
        $this->home = $this->directory.'/home';
        $this->capture = str_repeat('a', 32);
        mkdir($this->directory.'/evidence', 0700, true);
        mkdir($this->home.'/persistent/app/private/imports', 0700, true);
        file_put_contents($this->home.'/persistent/app/private/imports/pending.csv', 'disposable synthetic import');
        file_put_contents($this->directory.'/recovery.key', random_bytes(32));
        $this->profile = ['root' => $this->directory, 'keys' => ['recovery' => $this->directory.'/recovery.key']];
        $actor = User::factory()->admin()->create(['username' => 'synthetic-admin', 'remember_token' => 'old-admin-token']);
        $target = User::factory()->investigator()->create(['username' => 'synthetic-target', 'remember_token' => 'old-target-token']);
        User::factory()->supervisor()->create(['username' => 'synthetic-supervisor']);
        $this->register = [
            'version' => 1, 'environment' => 'casetrack-synthetic-20261129', 'operator' => 'synthetic-operator',
            'actor' => $actor->username, 'complete' => true, 'unknown_changes' => false, 'capture_id' => $this->capture,
            'accounts' => User::with('role')->orderBy('id')->get()->map(fn ($user) => [
                'id' => $user->id, 'username' => $user->username,
                'role' => $user->is($target) ? Role::SUPERVISOR : $user->role->role_name,
                'is_active' => ! $user->is($target),
            ])->all(),
            'case_changes' => [],
        ];
        foreach ([$actor->id, $target->id, null] as $index => $userId) {
            DB::table('sessions')->insert(['id' => 'old-session-'.$index, 'user_id' => $userId, 'payload' => 'synthetic', 'last_activity' => time()]);
        }
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);
        DB::table('job_batches')->insert(['id' => 'batch', 'name' => 'synthetic', 'total_jobs' => 1, 'pending_jobs' => 1, 'failed_jobs' => 0, 'failed_job_ids' => '[]', 'created_at' => time()]);
        DB::table('failed_jobs')->insert(['uuid' => 'failed', 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'synthetic']);
        DB::table('cache')->insert(['key' => 'work', 'value' => 'synthetic', 'expiration' => time() + 60]);
        DB::table('cache_locks')->insert(['key' => 'lock', 'owner' => 'synthetic', 'expiration' => time() + 60]);
    }

    protected function tearDown(): void
    {
        if (isset($this->directory) && is_dir($this->directory)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($this->directory);
        }
        parent::tearDown();
    }

    public function test_credentials_are_validated_before_physical_commit_and_receipt_follows_commit(): void
    {
        $commits = 0;
        app('events')->listen(TransactionCommitting::class, function () use (&$commits): void {
            $commits++;
            $this->assertSame(1, DB::transactionLevel());
            $this->assertFileDoesNotExist($this->destination().'.json');
            $passwords = $this->credentials();
            $this->assertSame(User::orderBy('id')->pluck('username')->all(), array_keys($passwords));
            foreach (User::all() as $user) {
                $this->assertTrue(Hash::check($passwords[$user->username], $user->password));
            }
            $this->assertGreaterThan(0, AuditLog::count());
        });
        $this->runReconciliation(new SyntheticReconciliation);
        $this->assertSame(1, $commits);
        $this->assertSame(0, DB::transactionLevel());
        $this->assertFileExists($this->destination().'.json');
        $this->assertSame($this->capture, Guard::json($this->destination().'.json')['capture_id']);
        $this->assertCommitted();
    }

    public function test_credential_write_failure_rolls_back_every_database_effect(): void
    {
        $before = $this->snapshot();
        $runner = new class extends SyntheticReconciliation
        {
            protected function writeNew(string $path, string $bytes): void
            {
                if (str_ends_with($path, '.box') && ! str_ends_with($path, '-work.box')) {
                    // Real create-new failure, after the nested service changed accounts/work/audits.
                    parent::writeNew($path.'/missing', $bytes);

                    return;
                }
                parent::writeNew($path, $bytes);
            }
        };
        $this->assertFailed($runner);
        $this->assertSame($before, $this->snapshot());
        $this->assertFileExists($this->destination().'-work.box');
        $this->assertDirectoryExists($this->directory.'/evidence/quarantined-imports-'.$this->capture);
        $this->assertFileDoesNotExist($this->destination().'.json');
    }

    public function test_credential_sync_failure_rolls_back_but_preserves_created_evidence(): void
    {
        $before = $this->snapshot();
        $runner = new class extends SyntheticReconciliation
        {
            private int $writes = 0;

            protected function synchronize($handle): void
            {
                if (++$this->writes === 2) {
                    // This native stream flushes but cannot fsync; exercise the checked PHP failure.
                    $unsupported = fopen('php://memory', 'w+b');
                    try {
                        parent::synchronize($unsupported);
                    } finally {
                        fclose($unsupported);
                    }

                    return;
                }
                parent::synchronize($handle);
            }
        };
        $this->assertFailed($runner);
        $this->assertSame($before, $this->snapshot());
        $this->assertNotEmpty($this->credentials());
        $this->assertFileDoesNotExist($this->destination().'.json');
    }

    public function test_credential_readback_validation_failure_rolls_back_and_keeps_evidence(): void
    {
        $before = $this->snapshot();
        $runner = new class extends SyntheticReconciliation
        {
            private int $writes = 0;

            protected function synchronize($handle): void
            {
                parent::synchronize($handle);
                if (++$this->writes === 2) {
                    fseek($handle, 0);
                    fwrite($handle, 'corrupt synthetic evidence');
                    parent::synchronize($handle);
                }
            }
        };
        $this->assertFailed($runner);
        $this->assertSame($before, $this->snapshot());
        $this->assertFileExists($this->destination().'.box');
        $this->assertFileDoesNotExist($this->destination().'.json');
    }

    public function test_failure_after_credential_validation_preserves_evidence_without_committing(): void
    {
        $before = $this->snapshot();
        $runner = new class extends SyntheticReconciliation
        {
            protected function persist(string $path, array $data, string $key): void
            {
                parent::persist($path, $data, $key);
                if (! str_ends_with($path, '-work.box')) {
                    throw new RuntimeException('synthetic failure before outer commit');
                }
            }
        };
        $this->assertFailed($runner);
        $this->assertSame($before, $this->snapshot());
        $hash = hash_file('sha256', $this->destination().'.box');
        $this->assertNotEmpty($this->credentials());
        $this->assertFailed(new SyntheticReconciliation);
        $this->assertSame($hash, hash_file('sha256', $this->destination().'.box'));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_receipt_failure_reports_failure_with_credentials_and_committed_state(): void
    {
        $runner = new class extends SyntheticReconciliation
        {
            protected function writeNew(string $path, string $bytes): void
            {
                if (str_ends_with($path, '.json')) {
                    if (DB::transactionLevel() !== 0) {
                        throw new RuntimeException('receipt attempted before commit');
                    }
                    parent::writeNew($path.'/missing', $bytes);

                    return;
                }
                parent::writeNew($path, $bytes);
            }
        };
        $this->assertFailed($runner);
        $this->assertCommitted();
        $this->assertNotEmpty($this->credentials());
        $this->assertFileDoesNotExist($this->destination().'.json');
    }

    public function test_each_prior_attempt_artifact_stops_before_service_or_quarantine(): void
    {
        $service = \Mockery::mock(SyntheticRecoveryService::class);
        $service->shouldNotReceive('reconcile');
        $this->app->instance(SyntheticRecoveryService::class, $service);
        foreach (['-work.box', '.box', '.json', 'quarantine'] as $artifact) {
            $path = $artifact === 'quarantine' ? $this->directory.'/evidence/quarantined-imports-'.$this->capture : $this->destination().$artifact;
            if ($artifact === 'quarantine') {
                mkdir($path);
            } else {
                file_put_contents($path, 'protected prior evidence');
            }
            $before = $this->snapshot();
            $this->assertFailed(new SyntheticReconciliation);
            $this->assertSame($before, $this->snapshot());
            $this->assertFileExists($this->home.'/persistent/app/private/imports/pending.csv');
            if ($artifact === 'quarantine') {
                rmdir($path);
            } else {
                $this->assertSame('protected prior evidence', file_get_contents($path));
                unlink($path);
            }
        }
    }

    public function test_interleaved_invocations_allow_only_exclusive_reservation_winner_to_proceed(): void
    {
        $service = \Mockery::mock(SyntheticRecoveryService::class)->makePartial();
        $service->shouldReceive('reconcile')->once()->passthru();
        $this->app->instance(SyntheticRecoveryService::class, $service);
        $winner = new SyntheticReconciliation;
        $winnerRun = fn () => $this->runReconciliation($winner);
        $loser = new class($winnerRun) extends SyntheticReconciliation
        {
            public function __construct(private \Closure $winner) {}

            protected function persist(string $path, array $data, string $key): void
            {
                // Both invocations passed preflight; the winner reserves while this one pauses.
                ($this->winner)();
                parent::persist($path, $data, $key);
            }
        };
        $before = $this->snapshot();
        $this->assertFailed($loser);
        $this->assertCommitted();
        $passwords = $this->credentials();
        $after = $this->snapshot();
        $hash = hash_file('sha256', $this->destination().'.box');
        $this->assertNotSame($before, $after);
        $this->assertFailed(new SyntheticReconciliation);
        $this->assertSame($after, $this->snapshot());
        $this->assertSame($passwords, $this->credentials());
        $this->assertSame($hash, hash_file('sha256', $this->destination().'.box'));
    }

    public function test_audit_failure_rolls_back_and_unsupported_stores_and_incomplete_register_are_refused(): void
    {
        $before = $this->snapshot();
        AuditLog::creating(static function (): never {
            throw new RuntimeException('synthetic audit failure');
        });
        try {
            $this->assertFailed(new SyntheticReconciliation);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertSame($before, $this->snapshot());
        // Each refused direct service call must retain its production environment/register checks.
        foreach (['store', 'coverage', 'actor'] as $probe) {
            $register = $this->register;
            config(['session.driver' => $probe === 'store' ? 'array' : 'database']);
            if ($probe === 'coverage') {
                array_pop($register['accounts']);
            }
            if ($probe === 'actor') {
                $register['actor'] = 'synthetic-target';
            }
            try {
                app(SyntheticRecoveryService::class)->reconcile($register, $this->work());
                $this->fail('Invalid recovery input accepted.');
            } catch (RuntimeException) {
                $this->assertSame($before, $this->snapshot());
            }
        }
    }

    public function test_monitoring_failures_and_successful_check_use_actual_isolated_status_store(): void
    {
        $php = PHP_OS_FAMILY === 'Windows' ? [PHP_BINARY, '-d', 'extension=php_sodium.dll'] : [PHP_BINARY];
        foreach (['retained', 'missing', 'corrupt', 'unwritable', 'success'] as $scenario) {
            $process = new Process([...$php, base_path('tests/Fixtures/SyntheticReconciliationStatus.php'), $scenario, $this->directory], null, PHP_OS_FAMILY === 'Windows' ? ['PHP_INI_SCAN_DIR' => false] : null);
            $process->run();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput().$process->getOutput());
            $this->assertSame('', $process->getErrorOutput(), 'No raw filesystem warnings may escape.');
            $this->assertSame("passed\n", str_replace("\r\n", "\n", $process->getOutput()));
        }
    }

    public function test_cli_failure_is_generic_and_nonzero_without_a_profile(): void
    {
        $php = PHP_OS_FAMILY === 'Windows' ? [PHP_BINARY, '-d', 'extension=php_sodium.dll'] : [PHP_BINARY];
        $process = new Process([...$php, base_path('deployment/reconcile-synthetic.php')], null, PHP_OS_FAMILY === 'Windows' ? ['PHP_INI_SCAN_DIR' => false] : null);
        $process->run();
        $this->assertSame(1, $process->getExitCode());
        $this->assertSame('', $process->getOutput());
        $this->assertSame("Synthetic recovery refused or failed; keep the target isolated.\n", str_replace("\r\n", "\n", $process->getErrorOutput()));
    }

    private function runReconciliation(SyntheticReconciliation $runner): void
    {
        $runner->reconcile($this->profile, $this->home, $this->capture, $this->register, json_encode($this->register, JSON_THROW_ON_ERROR));
    }

    private function assertFailed(SyntheticReconciliation $runner): void
    {
        $profile = null; // Database/file tests deliberately have no monitoring profile.
        $this->assertFalse(SyntheticReconciliation::execute(fn () => $this->runReconciliation($runner), $profile));
        $this->assertSame(0, DB::transactionLevel());
    }

    private function destination(): string
    {
        return $this->directory.'/evidence/reconciliation-'.$this->capture;
    }

    private function credentials(): array
    {
        $bytes = file_get_contents($this->destination().'.box');
        $plain = sodium_crypto_secretbox_open(substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), file_get_contents($this->profile['keys']['recovery']));
        $this->assertIsString($plain);

        return json_decode($plain, true, flags: JSON_THROW_ON_ERROR);
    }

    private function work(): array
    {
        $work = [];
        foreach (['jobs' => 'id', 'job_batches' => 'id', 'failed_jobs' => 'id', 'cache' => 'key', 'cache_locks' => 'key'] as $table => $key) {
            $work[$table] = DB::table($table)->orderBy($key)->get()->map(fn ($row) => (array) $row)->all();
        }

        return $work;
    }

    private function snapshot(): array
    {
        $state = $this->work();
        foreach (['users', 'sessions', 'audit_logs'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }

        return $state;
    }

    private function assertCommitted(): void
    {
        $this->assertSame(0, DB::table('sessions')->count());
        foreach (array_keys($this->work()) as $table) {
            $this->assertSame(0, DB::table($table)->count());
        }
        $this->assertSame(User::count(), AuditLog::where('action_performed', AuditLog::ACTION_RECOVERY_RECONCILED)->count());
        $this->assertSame(1, AuditLog::where('action_performed', AuditLog::ACTION_RECOVERY_WORK_QUARANTINED)->count());
        $target = User::where('username', 'synthetic-target')->firstOrFail();
        $this->assertFalse($target->is_active);
        $this->assertTrue($target->isSupervisor());
        $this->assertNotSame('old-target-token', $target->remember_token);
    }
}

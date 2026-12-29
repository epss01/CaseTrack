<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\CaseImportService;
use App\Support\AuditLogIntegrity;
use App\Support\ColumnEncryption;
use Carbon\CarbonImmutable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

class ImportHardeningAndAuditIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_staged_import_file_is_encrypted_on_disk_and_removed_after_commit(): void
    {
        Storage::fake('local');

        $actor = User::factory()->investigator()->create();
        $csv = "Docket No.,Title,Date of Docket,Incident Details,Victim Name,Victim Status,Victim Sector,Respondent Name\n"
            ."ENC-IMP-1,Confidential Staged Case Title,2026-01-05,Sensitive Narrative Details,Maria Secret Victim,Alive,Civilian,Secret Respondent\n";
        $upload = UploadedFile::fake()->createWithContent('cases.csv', $csv);

        $this->actingAs($actor)
            ->post(route('cases.import.preview'), ['file' => $upload])
            ->assertOk();

        $stagedPath = (string) session('case_import.path');
        $this->assertStringEndsWith('.csv.enc', $stagedPath);
        Storage::disk('local')->assertExists($stagedPath);

        $storedRaw = (string) Storage::disk('local')->get($stagedPath);
        $this->assertStringNotContainsString('Confidential Staged Case Title', $storedRaw);
        $this->assertStringNotContainsString('Maria Secret Victim', $storedRaw);
        $this->assertTrue(ColumnEncryption::looksLikePayload($storedRaw));

        $this->post(route('cases.import.store'))
            ->assertRedirect(route('cases.index'));

        Storage::disk('local')->assertMissing($stagedPath);
        $this->assertSame('Confidential Staged Case Title', CaseModel::sole()->case_title);
    }

    public function test_pruner_sweeps_abandoned_staged_imports_older_than_cutoff_and_keeps_recent_and_dotfiles(): void
    {
        Storage::fake('local');
        $now = CarbonImmutable::parse('2026-12-30 12:00:00');
        CarbonImmutable::setTestNow($now);

        Storage::disk('local')->put('imports/user-1-old.csv.enc', 'ciphertext-old');
        Storage::disk('local')->put('imports/user-1-recent.csv.enc', 'ciphertext-recent');
        Storage::disk('local')->put('imports/.gitignore', "*\n");

        touch(Storage::disk('local')->path('imports/user-1-old.csv.enc'), $now->subHours(25)->getTimestamp());
        touch(Storage::disk('local')->path('imports/user-1-recent.csv.enc'), $now->subHours(2)->getTimestamp());
        touch(Storage::disk('local')->path('imports/.gitignore'), $now->subDays(30)->getTimestamp());

        $this->artisan('casetrack:prune-ephemeral', ['--dry-run' => true])
            ->expectsOutput('Eligible abandoned staged import files (>24h): 1')
            ->assertSuccessful();
        Storage::disk('local')->assertExists('imports/user-1-old.csv.enc');

        $this->artisan('casetrack:prune-ephemeral')
            ->expectsOutput('Pruned abandoned staged import files (>24h): 1')
            ->assertSuccessful();

        Storage::disk('local')->assertMissing('imports/user-1-old.csv.enc');
        Storage::disk('local')->assertExists('imports/user-1-recent.csv.enc');
        Storage::disk('local')->assertExists('imports/.gitignore');

        $this->artisan('casetrack:prune-ephemeral', ['--import-hours' => '0'])->assertFailed();
        $this->artisan('casetrack:prune-ephemeral', ['--import-hours' => 'abc'])->assertFailed();
    }

    public function test_import_parser_rejects_disguised_formats_and_oversized_spreadsheets(): void
    {
        $service = new CaseImportService;
        $tempFiles = [];

        try {
            // HTML disguised as CSV
            $htmlCsv = sys_get_temp_dir().'/'.uniqid('bad_html_').'.csv';
            file_put_contents($htmlCsv, '<html><body><table><tr><td>Docket No.</td></tr></table></body></html>');
            $tempFiles[] = $htmlCsv;

            try {
                $service->parse($htmlCsv);
                $this->fail('Expected HTML disguised as CSV to be rejected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('CSV', $e->getMessage());
            }

            // Plaintext disguised as XLSX (missing ZIP PK magic header)
            $fakeXlsx = sys_get_temp_dir().'/'.uniqid('bad_xlsx_').'.xlsx';
            file_put_contents($fakeXlsx, "Docket No.,Title,Date of Docket\nA,B,2026-01-01\n");
            $tempFiles[] = $fakeXlsx;

            try {
                $service->parse($fakeXlsx);
                $this->fail('Expected plaintext disguised as XLSX to be rejected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('XLSX', $e->getMessage());
            }

            // XLSX exceeding MAX_COLUMNS cap (column AZ = 52 > 50)
            $wideSheet = new Spreadsheet;
            $wideSheet->getActiveSheet()->setCellValue('A1', 'Docket No.');
            $wideSheet->getActiveSheet()->setCellValue('AZ1', 'Overflow');
            $wideXlsx = sys_get_temp_dir().'/'.uniqid('wide_xlsx_').'.xlsx';
            (new Xlsx($wideSheet))->save($wideXlsx);
            $wideSheet->disconnectWorksheets();
            $tempFiles[] = $wideXlsx;

            try {
                $service->parse($wideXlsx);
                $this->fail('Expected oversized column spreadsheet to be rejected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('maximum supported size', $e->getMessage());
            }

            // CHR workbook with an unbounded merged-cell range extending past MAX_ROWS/MAX_COLUMNS
            $mergeBombSheet = new Spreadsheet;
            $ws = $mergeBombSheet->getActiveSheet();
            $ws->fromArray(['Docket No.', 'Case Title', 'Victim/s', 'Respondent/s'], null, 'A9');
            $ws->mergeCells('A9:AZ6000');
            $mergeBombXlsx = sys_get_temp_dir().'/'.uniqid('merge_bomb_').'.xlsx';
            (new Xlsx($mergeBombSheet))->save($mergeBombXlsx);
            $mergeBombSheet->disconnectWorksheets();
            $tempFiles[] = $mergeBombXlsx;

            try {
                $service->parse($mergeBombXlsx);
                $this->fail('Expected oversized merged-cell range to be rejected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('maximum supported size', $e->getMessage());
            }
        } finally {
            foreach ($tempFiles as $file) {
                @unlink($file);
            }
        }
    }

    public function test_csv_export_neutralizes_tab_cr_lf_and_leading_space_formula_triggers(): void
    {
        $investigator = User::factory()->investigator()->create();

        $payloads = [
            "\t=CMD|' /C calc'!A0",
            "\r+1+1",
            "\n-1+1",
            '   =SUM(A1:A2)',
            '  @SUM(A1:A2)',
            'Ordinary Case Title',
        ];

        foreach ($payloads as $index => $title) {
            $case = CaseModel::factory()->assignedTo($investigator)->create([
                'docket_no' => "CSV-SEC-{$index}",
                'case_title' => $title,
            ]);
            CaseTimeline::create(['case_id' => $case->id, 'date_of_docket' => '2026-01-05']);
        }

        $response = $this->actingAs($investigator)->get(route('reports.export'))->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString("'\t=CMD", $csv);
        $this->assertStringContainsString("'\r+1+1", $csv);
        $this->assertStringContainsString("'\n-1+1", $csv);
        $this->assertStringContainsString("'   =SUM(A1:A2)", $csv);
        $this->assertStringContainsString("'  @SUM(A1:A2)", $csv);
        $this->assertStringContainsString(',"Ordinary Case Title",', $csv);
    }

    public function test_audit_hash_chain_verifies_survives_app_key_rotation_and_detects_tampering(): void
    {
        $auditKey = 'base64:'.base64_encode(random_bytes(32));
        $oldAppKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
        $newAppKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

        config()->set('app.audit_hmac_key', $auditKey);
        $this->applyAppKeys($oldAppKey, []);

        $admin = User::factory()->admin()->create();
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();

        $first = AuditLog::record($investigator, $case, AuditLog::ACTION_CREATE);
        $second = AuditLog::record($admin, $case, AuditLog::ACTION_EDIT_ON_BEHALF, null, 'Sensitive coverage note');
        $third = AuditLog::record($admin, null, AuditLog::ACTION_ACCOUNT_PASSWORD_RESET, $investigator);

        $this->assertSame(AuditLogIntegrity::GENESIS_HASH, $first->prev_hash);
        $this->assertSame($first->row_hash, $second->prev_hash);
        $this->assertSame($second->row_hash, $third->prev_hash);

        // Chain verifies cleanly.
        $this->artisan('casetrack:verify-audit-chain')
            ->assertExitCode(0)
            ->expectsOutputToContain('Audit hash chain valid (3 row(s) verified');

        // Admin audit viewer never selects or exposes hash columns, case_id, or notes.
        $this->actingAs($admin)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertDontSee($first->row_hash)
            ->assertViewHas('logs', function ($logs): bool {
                foreach ($logs as $log) {
                    $this->assertArrayNotHasKey('prev_hash', $log->getAttributes());
                    $this->assertArrayNotHasKey('row_hash', $log->getAttributes());
                }

                return true;
            });

        // Rotating APP_KEY and re-encrypting audit_logs.notes must NOT invalidate the HMAC chain.
        $this->applyAppKeys($newAppKey, [$oldAppKey]);
        $this->artisan('casetrack:reencrypt')->assertExitCode(0);
        $this->applyAppKeys($newAppKey, []);

        $this->artisan('casetrack:verify-audit-chain')
            ->assertExitCode(0)
            ->expectsOutputToContain('Audit hash chain valid');

        // Tampering with encrypted notes (re-encrypted under valid APP_KEY!) is caught immediately.
        DB::table('audit_logs')->where('id', $second->id)->update([
            'notes' => Crypt::encryptString('Altered note text'),
        ]);
        $this->artisan('casetrack:verify-audit-chain')
            ->assertExitCode(1)
            ->expectsOutputToContain("Row HMAC mismatch at audit_logs#{$second->id}");

        // Restore valid note and verify tail truncation (deleting the last row) is caught via audit_log_chain_state.
        DB::table('audit_logs')->where('id', $second->id)->update([
            'notes' => Crypt::encryptString('Sensitive coverage note'),
        ]);
        $this->artisan('casetrack:verify-audit-chain')->assertExitCode(0);

        DB::table('audit_logs')->where('id', $third->id)->delete();
        $this->artisan('casetrack:verify-audit-chain')
            ->assertExitCode(1)
            ->expectsOutputToContain('tip mismatch');
    }

    public function test_audit_chain_requires_dedicated_key_in_production_and_backfills_legacy_rows(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();

        // Simulate legacy unchained rows predating migration.
        DB::table('audit_logs')->insert([
            [
                'user_id' => $investigator->id,
                'target_user_id' => null,
                'case_id' => $case->id,
                'action_performed' => AuditLog::ACTION_CREATE,
                'notes' => Crypt::encryptString('Legacy audit note'),
                'timestamp' => '2026-10-01 08:00:00',
                'prev_hash' => null,
                'row_hash' => null,
            ],
            [
                'user_id' => $investigator->id,
                'target_user_id' => null,
                'case_id' => $case->id,
                'action_performed' => AuditLog::ACTION_EDIT,
                'notes' => null,
                'timestamp' => '2026-10-02 09:30:00',
                'prev_hash' => null,
                'row_hash' => null,
            ],
        ]);

        AuditLogIntegrity::backfillExistingRows();

        $this->artisan('casetrack:verify-audit-chain')
            ->assertExitCode(0)
            ->expectsOutputToContain('2 row(s) verified');

        // Production environment must fail closed when CASETRACK_AUDIT_HMAC_KEY is blank or too short.
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            config()->set('app.audit_hmac_key', '');
            $this->artisan('casetrack:verify-audit-chain')
                ->assertExitCode(1)
                ->expectsOutputToContain('CASETRACK_AUDIT_HMAC_KEY must be configured in production');

            config()->set('app.audit_hmac_key', 'short-weak-key');
            $this->artisan('casetrack:verify-audit-chain')
                ->assertExitCode(1)
                ->expectsOutputToContain('at least 32 bytes');

            config()->set('app.audit_hmac_key', 'base64:'.base64_encode(random_bytes(16)));
            $this->artisan('casetrack:verify-audit-chain')
                ->assertExitCode(1)
                ->expectsOutputToContain('at least 32 bytes');

            config()->set('app.audit_hmac_key', 'base64:'.base64_encode(random_bytes(32)));
            AuditLogIntegrity::backfillExistingRows();
            $this->artisan('casetrack:verify-audit-chain')
                ->assertExitCode(0)
                ->expectsOutputToContain('2 row(s) verified');
        } finally {
            $this->app['env'] = $originalEnv;
            config()->set('app.audit_hmac_key', '');
        }
    }

    public function test_audit_chain_verification_stays_consistent_when_an_entry_is_appended_mid_scan(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();

        AuditLog::record($investigator, $case, AuditLog::ACTION_CREATE);

        $injected = false;
        DB::listen(function ($query) use (&$injected, $investigator, $case): void {
            if (! $injected && str_contains($query->sql, 'from "audit_logs"') && str_contains($query->sql, '"id" > ?')) {
                $injected = true;
                AuditLog::record($investigator, $case, AuditLog::ACTION_EDIT, null, 'Concurrent append during verification');
            }
        });

        $result = AuditLogIntegrity::verifyChain();

        $this->assertTrue($injected);
        $this->assertTrue($result['valid']);
        $this->assertSame(2, $result['checked']);
    }

    public function test_audit_chain_migration_fails_fast_before_ddl_and_resumes_safely_after_partial_ddl(): void
    {
        $migration = require database_path('migrations/2026_12_30_000002_add_integrity_chain_to_audit_logs_table.php');
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();

        $migration->down();
        $this->assertFalse(Schema::hasTable('audit_log_chain_state'));

        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            config()->set('app.audit_hmac_key', '');

            try {
                $migration->up();
                $this->fail('Expected migration up() to fail when CASETRACK_AUDIT_HMAC_KEY is missing in production.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('CASETRACK_AUDIT_HMAC_KEY must be configured in production', $e->getMessage());
            }

            // Fail-fast key check must run before creating tables or columns.
            $this->assertFalse(Schema::hasTable('audit_log_chain_state'));
            $this->assertFalse(Schema::hasColumn('audit_logs', 'prev_hash'));
            $this->assertFalse(Schema::hasColumn('audit_logs', 'row_hash'));

            // Simulate a previously failed MariaDB run that committed DDL before failing on backfill.
            Schema::create('audit_log_chain_state', function ($table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('last_audit_id')->nullable();
                $table->char('last_row_hash', 64);
            });
            DB::table('audit_log_chain_state')->insert([
                'id' => AuditLogIntegrity::CHAIN_STATE_ID,
                'last_audit_id' => null,
                'last_row_hash' => AuditLogIntegrity::GENESIS_HASH,
            ]);
            Schema::table('audit_logs', function ($table): void {
                $table->char('prev_hash', 64)->nullable();
                $table->char('row_hash', 64)->nullable();
            });
            DB::table('audit_logs')->insert([
                'user_id' => $investigator->id,
                'target_user_id' => null,
                'case_id' => $case->id,
                'action_performed' => AuditLog::ACTION_CREATE,
                'notes' => Crypt::encryptString('Pre-chain note'),
                'timestamp' => '2026-10-05 10:00:00',
                'prev_hash' => null,
                'row_hash' => null,
            ]);

            config()->set('app.audit_hmac_key', 'base64:'.base64_encode(random_bytes(32)));

            $migration->up();

            $this->artisan('casetrack:verify-audit-chain')
                ->assertExitCode(0)
                ->expectsOutputToContain('1 row(s) verified');
        } finally {
            $this->app['env'] = $originalEnv;
            config()->set('app.audit_hmac_key', '');
        }
    }

    public function test_deployment_and_production_env_templates_include_hardening_defaults(): void
    {
        $prodEnv = (string) file_get_contents(base_path('.env.production.example'));
        $this->assertStringContainsString('LOG_STACK=daily', $prodEnv);
        $this->assertStringContainsString('LOG_DAILY_DAYS=14', $prodEnv);
        $this->assertStringContainsString('CASETRACK_AUDIT_HMAC_KEY=', $prodEnv);
        $this->assertStringContainsString('MYSQL_ATTR_SSL_CA=', $prodEnv);
        $this->assertStringContainsString('MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true', $prodEnv);

        $apache = (string) file_get_contents(base_path('deployment/apache/casetrack-https.conf.template'));
        $this->assertStringContainsString('Header always unset X-Powered-By', $apache);
        $this->assertStringContainsString('Strict-Transport-Security', $apache);
        $this->assertStringContainsString('X-Frame-Options', $apache);
        $this->assertStringContainsString('Referrer-Policy', $apache);
        $this->assertStringContainsString('casetrack_no_query', $apache);
    }

    /**
     * @param  list<string>  $previousKeys
     */
    private function applyAppKeys(string $key, array $previousKeys): void
    {
        config()->set('app.key', $key);
        config()->set('app.previous_keys', $previousKeys);

        $parse = static function (string $value): string {
            return str_starts_with($value, 'base64:')
                ? (string) base64_decode(substr($value, 7), true)
                : $value;
        };

        $encrypter = (new Encrypter($parse($key), (string) config('app.cipher', 'AES-256-CBC')))
            ->previousKeys(array_map($parse, $previousKeys));

        $this->app->instance('encrypter', $encrypter);
        Crypt::swap($encrypter);
    }
}

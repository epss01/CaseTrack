<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\Complainant;
use App\Models\Respondent;
use App\Models\User;
use App\Models\Victim;
use App\Support\ColumnEncryption;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DatabaseColumnEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_sensitive_columns_are_encrypted_at_rest_and_round_trip_through_eloquent(): void
    {
        $investigator = User::factory()->investigator()->create();

        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'docket_no' => 'CHR-VIII-2026-8801',
            'case_title' => 'Sensitive Arrest Narrative Title',
            'incident_details' => 'Detailed violation account naming witnesses and location.',
            'action_taken' => 'Issued subpoena and interviewed barangay witness.',
            'source_info' => 'Confidential Barangay Referral',
        ]);

        $victim = Victim::factory()->create([
            'case_id' => $case->id,
            'name' => 'Juan Niño Dela Cruz',
            'age' => 17,
            'status' => 'Detained',
            'sector' => 'Minor / Youth',
        ]);

        $infantVictim = Victim::factory()->create([
            'case_id' => $case->id,
            'name' => 'Baby Zero Age',
            'age' => 0,
            'status' => 'Protected',
            'sector' => 'Infant',
        ]);

        $unknownAgeVictim = Victim::factory()->create([
            'case_id' => $case->id,
            'name' => 'Unknown Age Victim',
            'age' => null,
            'status' => 'Alive',
            'sector' => 'Civilian',
        ]);

        $respondent = Respondent::factory()->create([
            'case_id' => $case->id,
            'name' => 'PO3 Roberto Santos',
            'age' => 38,
            'status' => 'Active Duty',
            'sector' => 'PNP',
        ]);

        $complainant = Complainant::factory()->create([
            'case_id' => $case->id,
            'name' => 'Maria Clara Reyes',
        ]);

        $timeline = CaseTimeline::factory()->create([
            'case_id' => $case->id,
            'date_submitted_to' => 'CHR Central Office Legal Division',
        ]);

        $audit = AuditLog::record(
            $investigator,
            $case,
            AuditLog::ACTION_EDIT_ON_BEHALF,
            null,
            'Supervisor coverage note mentioning witness details.'
        );

        $rawCase = DB::table('cases')->where('id', $case->id)->sole();
        $this->assertSame('CHR-VIII-2026-8801', $rawCase->docket_no);
        $this->assertNotSame('Sensitive Arrest Narrative Title', $rawCase->case_title);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawCase->case_title));
        $this->assertNotSame('Detailed violation account naming witnesses and location.', $rawCase->incident_details);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawCase->incident_details));
        $this->assertNotSame('Issued subpoena and interviewed barangay witness.', $rawCase->action_taken);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawCase->action_taken));
        $this->assertNotSame('Confidential Barangay Referral', $rawCase->source_info);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawCase->source_info));

        $rawVictim = DB::table('victims')->where('id', $victim->id)->sole();
        foreach (['name' => 'Juan Niño Dela Cruz', 'age' => '17', 'status' => 'Detained', 'sector' => 'Minor / Youth'] as $col => $plain) {
            $this->assertNotSame($plain, $rawVictim->{$col});
            $this->assertTrue(ColumnEncryption::looksLikePayload($rawVictim->{$col}));
        }

        $rawUnknownAge = DB::table('victims')->where('id', $unknownAgeVictim->id)->sole();
        $this->assertNull($rawUnknownAge->age);

        $rawRespondent = DB::table('respondents')->where('id', $respondent->id)->sole();
        foreach (['name' => 'PO3 Roberto Santos', 'age' => '38', 'status' => 'Active Duty', 'sector' => 'PNP'] as $col => $plain) {
            $this->assertNotSame($plain, $rawRespondent->{$col});
            $this->assertTrue(ColumnEncryption::looksLikePayload($rawRespondent->{$col}));
        }

        $rawComplainant = DB::table('complainants')->where('id', $complainant->id)->sole();
        $this->assertNotSame('Maria Clara Reyes', $rawComplainant->name);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawComplainant->name));

        $rawTimeline = DB::table('case_timelines')->where('id', $timeline->id)->sole();
        $this->assertNotSame('CHR Central Office Legal Division', $rawTimeline->date_submitted_to);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawTimeline->date_submitted_to));

        $rawAudit = DB::table('audit_logs')->where('id', $audit->id)->sole();
        $this->assertNotSame('Supervisor coverage note mentioning witness details.', $rawAudit->notes);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawAudit->notes));

        // Fresh Eloquent reads decrypt every value accurately.
        $freshCase = CaseModel::with(['victims', 'respondents', 'complainants', 'timeline'])->findOrFail($case->id);
        $this->assertSame('Sensitive Arrest Narrative Title', $freshCase->case_title);
        $this->assertSame('Detailed violation account naming witnesses and location.', $freshCase->incident_details);
        $this->assertSame('Issued subpoena and interviewed barangay witness.', $freshCase->action_taken);
        $this->assertSame('Confidential Barangay Referral', $freshCase->source_info);
        $this->assertSame('Juan Niño Dela Cruz', $victim->fresh()->name);
        $this->assertSame(17, $victim->fresh()->age);
        $this->assertSame(0, $infantVictim->fresh()->age);
        $this->assertNull($unknownAgeVictim->fresh()->age);
        $this->assertSame(38, $respondent->fresh()->age);
        $this->assertSame('Maria Clara Reyes', $complainant->fresh()->name);
        $this->assertSame('CHR Central Office Legal Division', $timeline->fresh()->date_submitted_to);
        $this->assertSame('Supervisor coverage note mentioning witness details.', $audit->fresh()->notes);
    }

    public function test_encrypted_nullable_int_cast_rejects_non_integer_values(): void
    {
        $victim = new Victim;

        $this->expectException(InvalidArgumentException::class);
        $victim->age = 'seventeen';
    }

    public function test_session_encryption_is_enabled_by_default(): void
    {
        $original = getenv('SESSION_ENCRYPT');
        $originalEnv = $_ENV['SESSION_ENCRYPT'] ?? null;
        $originalServer = $_SERVER['SESSION_ENCRYPT'] ?? null;

        try {
            putenv('SESSION_ENCRYPT');
            unset($_ENV['SESSION_ENCRYPT'], $_SERVER['SESSION_ENCRYPT']);

            /** @var array<string, mixed> $sessionConfig */
            $sessionConfig = require config_path('session.php');
            $this->assertTrue($sessionConfig['encrypt']);
        } finally {
            if ($original !== false) {
                putenv("SESSION_ENCRYPT={$original}");
            }
            if ($originalEnv !== null) {
                $_ENV['SESSION_ENCRYPT'] = $originalEnv;
            }
            if ($originalServer !== null) {
                $_SERVER['SESSION_ENCRYPT'] = $originalServer;
            }
        }

        $this->assertStringContainsString('SESSION_ENCRYPT=true', (string) file_get_contents(base_path('.env.example')));
        $this->assertStringContainsString('SESSION_ENCRYPT=true', (string) file_get_contents(base_path('.env.production.example')));
    }

    public function test_backfill_encrypts_plaintext_rows_including_soft_deleted_cases_and_is_idempotent(): void
    {
        $investigator = User::factory()->investigator()->create();

        $activeCaseId = DB::table('cases')->insertGetId([
            'docket_no' => 'CHR-VIII-2026-9001',
            'case_title' => 'Legacy Plaintext Active Title',
            'incident_details' => 'Legacy plaintext incident text.',
            'source_info' => null,
            'investigator_id' => $investigator->id,
            'status' => CaseModel::STATUS_DOCKETED,
            'complexity_weight' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $deletedCaseId = DB::table('cases')->insertGetId([
            'docket_no' => 'CHR-VIII-2026-9002',
            'case_title' => 'Legacy Soft-Deleted Title',
            'incident_details' => 'Soft-deleted narrative.',
            'source_info' => 'Legacy Source',
            'investigator_id' => $investigator->id,
            'status' => CaseModel::STATUS_DOCKETED,
            'complexity_weight' => 2,
            'deleted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $victimId = DB::table('victims')->insertGetId([
            'case_id' => $activeCaseId,
            'name' => 'Legacy Victim',
            'age' => '24',
            'status' => 'Alive',
            'sector' => 'Farmer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ColumnEncryption::encryptPlaintextColumns();

        $firstCipher = DB::table('cases')->where('id', $activeCaseId)->value('case_title');
        $this->assertTrue(ColumnEncryption::looksLikePayload($firstCipher));
        $this->assertNull(DB::table('cases')->where('id', $activeCaseId)->value('source_info'));

        // Re-running backfill must not double-encrypt already encrypted rows.
        ColumnEncryption::encryptPlaintextColumns();
        $this->assertSame($firstCipher, DB::table('cases')->where('id', $activeCaseId)->value('case_title'));

        $this->assertSame('Legacy Plaintext Active Title', CaseModel::findOrFail($activeCaseId)->case_title);
        $this->assertSame('Legacy Soft-Deleted Title', CaseModel::withTrashed()->findOrFail($deletedCaseId)->case_title);
        $this->assertSame(24, Victim::findOrFail($victimId)->age);

        // Rollback helper restores exact plaintext values.
        ColumnEncryption::decryptColumnsForRollback();
        $this->assertSame('Legacy Plaintext Active Title', DB::table('cases')->where('id', $activeCaseId)->value('case_title'));
        $this->assertSame('Legacy Soft-Deleted Title', DB::table('cases')->where('id', $deletedCaseId)->value('case_title'));
        $this->assertSame('24', (string) DB::table('victims')->where('id', $victimId)->value('age'));
    }

    public function test_key_rotation_and_reencrypt_command_rotate_ciphertexts_safely(): void
    {
        $oldKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
        $newKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

        $this->applyKeys($oldKey, []);

        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'case_title' => 'Rotated Case Title',
            'incident_details' => 'Rotated incident narrative.',
            'action_taken' => 'Rotated investigator action.',
            'source_info' => 'Rotated source',
        ]);
        $softDeleted = CaseModel::factory()->assignedTo($investigator)->create([
            'case_title' => 'Rotated Deleted Case',
        ]);
        $softDeleted->delete();

        $victim = Victim::factory()->create(['case_id' => $case->id, 'name' => 'Rotated Victim', 'age' => 31]);
        $audit = AuditLog::record($investigator, $case, AuditLog::ACTION_EDIT, null, 'Rotated audit note');

        $oldCipher = DB::table('cases')->where('id', $case->id)->value('case_title');

        // Rotate APP_KEY while keeping the prior key in APP_PREVIOUS_KEYS.
        $this->applyKeys($newKey, [$oldKey]);

        // Existing rows still decrypt transparently via APP_PREVIOUS_KEYS.
        $this->assertSame('Rotated Case Title', $case->fresh()->case_title);
        $this->assertSame('Rotated investigator action.', $case->fresh()->action_taken);

        // Dry run reports eligible values without modifying stored ciphertexts.
        $this->artisan('casetrack:reencrypt', ['--dry-run' => true])
            ->assertExitCode(0)
            ->expectsOutputToContain('Dry run complete');
        $this->assertSame($oldCipher, DB::table('cases')->where('id', $case->id)->value('case_title'));

        // Live re-encryption updates all previous-key rows (including soft-deleted cases).
        $this->artisan('casetrack:reencrypt')
            ->assertExitCode(0)
            ->expectsOutputToContain('Re-encryption complete');

        $rotatedCipher = DB::table('cases')->where('id', $case->id)->value('case_title');
        $this->assertNotSame($oldCipher, $rotatedCipher);

        // Second run finds 0 values needing re-encryption.
        $this->artisan('casetrack:reencrypt', ['--dry-run' => true])
            ->assertExitCode(0)
            ->expectsOutputToContain('0 value(s) eligible');

        // Force mode rotates IVs even when already on the current key.
        $this->artisan('casetrack:reencrypt', ['--force' => true])
            ->assertExitCode(0);
        $this->assertNotSame($rotatedCipher, DB::table('cases')->where('id', $case->id)->value('case_title'));

        // Drop old key completely from APP_PREVIOUS_KEYS — every row must still decrypt cleanly.
        $this->applyKeys($newKey, []);
        $this->assertSame('Rotated Case Title', $case->fresh()->case_title);
        $this->assertSame('Rotated investigator action.', $case->fresh()->action_taken);
        $this->assertSame('Rotated Deleted Case', CaseModel::withTrashed()->findOrFail($softDeleted->id)->case_title);
        $this->assertSame('Rotated Victim', $victim->fresh()->name);
        $this->assertSame(31, $victim->fresh()->age);
        $this->assertSame('Rotated audit note', $audit->fresh()->notes);
    }

    public function test_reencrypt_command_fails_closed_when_prior_key_is_missing(): void
    {
        $oldKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
        $unrelatedKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

        $this->applyKeys($oldKey, []);
        $investigator = User::factory()->investigator()->create();
        CaseModel::factory()->assignedTo($investigator)->create(['case_title' => 'Locked Title']);

        $this->applyKeys($unrelatedKey, []);

        $this->artisan('casetrack:reencrypt')
            ->assertExitCode(1)
            ->expectsOutputToContain('APP_PREVIOUS_KEYS');
    }

    public function test_rollback_fails_closed_if_decrypted_age_exceeds_tinyint_range(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create();
        Victim::factory()->create(['case_id' => $case->id, 'age' => 300]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsignedTinyInteger');
        ColumnEncryption::decryptColumnsForRollback();
    }

    public function test_encrypted_search_treats_percent_and_underscore_literally_and_matches_unicode(): void
    {
        $investigator = User::factory()->investigator()->create();

        $unicodeCase = CaseModel::factory()->assignedTo($investigator)->create(['case_title' => 'Barangay Sto. Niño Complaint']);
        $literalCase = CaseModel::factory()->assignedTo($investigator)->create(['case_title' => '100% Verified Case_Alpha']);
        $otherCase = CaseModel::factory()->assignedTo($investigator)->create(['case_title' => 'Unrelated Matter']);

        $this->actingAs($investigator)
            ->get(route('cases.index', ['search' => 'niño']))
            ->assertOk()
            ->assertSee($unicodeCase->docket_no)
            ->assertDontSee($otherCase->docket_no);

        $this->actingAs($investigator)
            ->get(route('cases.index', ['search' => '100%']))
            ->assertOk()
            ->assertSee($literalCase->docket_no)
            ->assertDontSee($otherCase->docket_no);

        $this->actingAs($investigator)
            ->get(route('cases.index', ['search' => '%']))
            ->assertOk()
            ->assertSee($literalCase->docket_no)
            ->assertDontSee($otherCase->docket_no);
    }

    public function test_backfill_does_not_overwrite_a_concurrent_edit_between_read_and_update(): void
    {
        $investigator = User::factory()->investigator()->create();

        $caseId = DB::table('cases')->insertGetId([
            'docket_no' => 'CHR-VIII-2026-9910',
            'case_title' => 'Stale Plaintext Title',
            'incident_details' => 'Initial details.',
            'source_info' => null,
            'investigator_id' => $investigator->id,
            'status' => CaseModel::STATUS_DOCKETED,
            'complexity_weight' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $injected = false;
        DB::listen(function ($query) use (&$injected, $caseId): void {
            if (! $injected && str_contains($query->sql, 'from "cases"') && str_contains($query->sql, '"id" > ?')) {
                $injected = true;
                DB::table('cases')->where('id', $caseId)->update([
                    'case_title' => 'Concurrent Newer Title',
                ]);
            }
        });

        ColumnEncryption::encryptPlaintextColumns();

        $this->assertTrue($injected);
        $rawTitle = DB::table('cases')->where('id', $caseId)->value('case_title');
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawTitle));
        $this->assertSame('Concurrent Newer Title', CaseModel::findOrFail($caseId)->case_title);
    }

    public function test_reencrypt_does_not_overwrite_a_concurrent_edit_between_read_and_update(): void
    {
        $oldKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));
        $newKey = 'base64:'.base64_encode(Encrypter::generateKey('AES-256-CBC'));

        $this->applyKeys($oldKey, []);
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'case_title' => 'Before Rotation Title',
        ]);

        $this->applyKeys($newKey, [$oldKey]);

        $injected = false;
        DB::listen(function ($query) use (&$injected, $case): void {
            if (! $injected && str_contains($query->sql, 'from "cases"') && str_contains($query->sql, '"id" > ?')) {
                $injected = true;
                DB::table('cases')->where('id', $case->id)->update([
                    'case_title' => Crypt::encryptString('Concurrent Edit During Rotation'),
                ]);
            }
        });

        $this->artisan('casetrack:reencrypt')->assertExitCode(0);

        $this->assertTrue($injected);
        $this->applyKeys($newKey, []);
        $this->assertSame('Concurrent Edit During Rotation', $case->fresh()->case_title);
    }

    /**
     * @param  list<string>  $previousKeys
     */
    private function applyKeys(string $key, array $previousKeys): void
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

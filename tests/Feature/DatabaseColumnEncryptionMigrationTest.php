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
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseColumnEncryptionMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_migration_rollback_and_reapply_preserves_parent_and_child_rows(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'case_title' => 'Roundtrip Migration Title',
            'incident_details' => 'Roundtrip details.',
            'source_info' => 'Roundtrip source',
        ]);
        $victim = Victim::factory()->create([
            'case_id' => $case->id,
            'name' => 'Roundtrip Victim',
            'age' => 42,
            'status' => 'Alive',
            'sector' => 'Labor',
        ]);
        $respondent = Respondent::factory()->create([
            'case_id' => $case->id,
            'name' => 'Roundtrip Respondent',
            'age' => 35,
            'status' => 'Active',
            'sector' => 'Police',
        ]);
        $complainant = Complainant::factory()->create([
            'case_id' => $case->id,
            'name' => 'Roundtrip Complainant',
        ]);
        $timeline = CaseTimeline::factory()->create([
            'case_id' => $case->id,
            'date_submitted_to' => 'CHR Central Office',
        ]);
        $audit = AuditLog::record($investigator, $case, AuditLog::ACTION_EDIT, null, 'Roundtrip audit note');

        $migrationPath = 'database/migrations/2026_12_30_000000_encrypt_sensitive_database_columns.php';

        Artisan::call('migrate:rollback', ['--path' => $migrationPath]);

        $this->assertSame('Roundtrip Migration Title', DB::table('cases')->where('id', $case->id)->value('case_title'));
        $this->assertSame('Roundtrip Victim', DB::table('victims')->where('id', $victim->id)->value('name'));
        $this->assertSame(42, (int) DB::table('victims')->where('id', $victim->id)->value('age'));
        $this->assertSame('Roundtrip Respondent', DB::table('respondents')->where('id', $respondent->id)->value('name'));
        $this->assertSame(35, (int) DB::table('respondents')->where('id', $respondent->id)->value('age'));
        $this->assertSame('Roundtrip Complainant', DB::table('complainants')->where('id', $complainant->id)->value('name'));
        $this->assertSame('CHR Central Office', DB::table('case_timelines')->where('id', $timeline->id)->value('date_submitted_to'));
        $this->assertSame('Roundtrip audit note', DB::table('audit_logs')->where('id', $audit->id)->value('notes'));
        $this->assertSame($case->id, (int) DB::table('audit_logs')->where('id', $audit->id)->value('case_id'));

        Artisan::call('migrate', ['--path' => $migrationPath]);

        $rawTitle = DB::table('cases')->where('id', $case->id)->value('case_title');
        $rawVictimAge = DB::table('victims')->where('id', $victim->id)->value('age');
        $this->assertNotSame('Roundtrip Migration Title', $rawTitle);
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawTitle));
        $this->assertTrue(ColumnEncryption::looksLikePayload($rawVictimAge));

        $this->assertSame('Roundtrip Migration Title', $case->fresh()->case_title);
        $this->assertSame('Roundtrip Victim', $victim->fresh()->name);
        $this->assertSame(42, $victim->fresh()->age);
        $this->assertSame('Roundtrip Respondent', $respondent->fresh()->name);
        $this->assertSame(35, $respondent->fresh()->age);
        $this->assertSame('Roundtrip Complainant', $complainant->fresh()->name);
        $this->assertSame('CHR Central Office', $timeline->fresh()->date_submitted_to);
        $this->assertSame('Roundtrip audit note', $audit->fresh()->notes);
        $this->assertSame($case->id, $audit->fresh()->case_id);
    }
}

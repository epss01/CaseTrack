<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\Complainant;
use App\Models\Respondent;
use App\Models\User;
use App\Models\Victim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FirSnapshotAndImportDefaultTest extends TestCase
{
    use RefreshDatabase;

    private function csv(array $rows): UploadedFile
    {
        $content = '';
        foreach ($rows as $row) {
            $handle = fopen('php://temp', 'r+');
            fputcsv($handle, $row, escape: '');
            rewind($handle);
            $content .= stream_get_contents($handle);
            fclose($handle);
        }

        return UploadedFile::fake()->createWithContent('import.csv', $content);
    }

    public function test_timeline_captures_freezes_clears_and_recaptures_fir_snapshot_atomically(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create([
            'complexity_weight' => 2,
            'status' => CaseModel::STATUS_UNDER_INVESTIGATION,
        ]);
        $case->timeline()->create(['date_of_docket' => '2026-02-01']);
        Victim::factory()->create(['case_id' => $case->id]);
        Respondent::factory()->count(2)->create(['case_id' => $case->id]);
        Complainant::factory()->create(['case_id' => $case->id]);

        // 1. First FIR capture freezes complexity (2) and V/R/C counts (1, 2, 1).
        $this->actingAs($investigator)->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => '2026-03-10',
        ])->assertRedirect(route('cases.show', $case));

        $case->refresh()->load('timeline');
        $this->assertSame(2, $case->timeline->fir_snapshot_complexity);
        $this->assertSame(1, $case->timeline->fir_snapshot_victims_count);
        $this->assertSame(2, $case->timeline->fir_snapshot_respondents_count);
        $this->assertSame(1, $case->timeline->fir_snapshot_complainants_count);
        $this->assertSame(1, AuditLog::where('case_id', $case->id)->where('action_performed', AuditLog::ACTION_TIMELINE_UPDATE)->count());

        // 2. Post-FIR edits to complexity/parties + editing date_fir_submitted (typo fix) keep snapshot frozen.
        $case->update(['complexity_weight' => 5]);
        Victim::factory()->count(2)->create(['case_id' => $case->id]);

        $this->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => '2026-03-12',
        ])->assertRedirect(route('cases.show', $case));

        $case->refresh()->load('timeline');
        $this->assertSame('2026-03-12', $case->timeline->date_fir_submitted->toDateString());
        $this->assertSame(2, $case->timeline->fir_snapshot_complexity);
        $this->assertSame(1, $case->timeline->fir_snapshot_victims_count);
        $this->assertSame(2, $case->timeline->fir_snapshot_respondents_count);
        $this->assertSame(1, $case->timeline->fir_snapshot_complainants_count);

        // 2b. Partial PUT omitting date_fir_submitted must preserve date_fir_submitted AND its frozen snapshot,
        // and spoofed fir_snapshot_* inputs must be ignored.
        $this->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_submitted_to' => 'Regional Office VIII',
            'fir_snapshot_complexity' => 5,
            'fir_snapshot_victims_count' => 99,
        ])->assertRedirect(route('cases.show', $case));

        $case->refresh()->load('timeline');
        $this->assertSame('2026-03-12', $case->timeline->date_fir_submitted->toDateString());
        $this->assertSame(2, $case->timeline->fir_snapshot_complexity);
        $this->assertSame(1, $case->timeline->fir_snapshot_victims_count);
        $this->assertSame(2, $case->timeline->fir_snapshot_respondents_count);
        $this->assertSame(1, $case->timeline->fir_snapshot_complainants_count);

        // 3. Stale lock_version rejects update without mutating snapshot or date.
        $this->from(route('cases.timeline.edit', $case))->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version - 1,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => null,
        ])->assertSessionHasErrors('lock_version');
        $this->assertSame(2, $case->fresh()->timeline->fir_snapshot_complexity);

        // 4. Clearing date_fir_submitted clears all snapshot columns.
        $this->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => null,
        ])->assertRedirect(route('cases.show', $case));

        $case->refresh()->load('timeline');
        $this->assertNull($case->timeline->date_fir_submitted);
        $this->assertNull($case->timeline->fir_snapshot_complexity);
        $this->assertNull($case->timeline->fir_snapshot_victims_count);
        $this->assertNull($case->timeline->fir_snapshot_respondents_count);
        $this->assertNull($case->timeline->fir_snapshot_complainants_count);

        // 5. Re-recording date_fir_submitted captures the updated complexity (5) and V/R/C counts (3, 2, 1).
        $this->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => '2026-03-15',
        ])->assertRedirect(route('cases.show', $case));

        $case->refresh()->load('timeline');
        $this->assertSame(5, $case->timeline->fir_snapshot_complexity);
        $this->assertSame(3, $case->timeline->fir_snapshot_victims_count);
        $this->assertSame(2, $case->timeline->fir_snapshot_respondents_count);
        $this->assertSame(1, $case->timeline->fir_snapshot_complainants_count);
    }

    public function test_first_time_fir_capture_works_when_no_prior_timeline_row_exists(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create(['complexity_weight' => 4]);
        Victim::factory()->count(2)->create(['case_id' => $case->id]);
        Respondent::factory()->create(['case_id' => $case->id]);

        $this->actingAs($investigator)->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-02-01',
            'date_fir_submitted' => '2026-02-20',
            'fir_snapshot_complexity' => 1,
        ])->assertRedirect(route('cases.show', $case));

        $timeline = $case->fresh()->timeline;
        $this->assertSame(4, $timeline->fir_snapshot_complexity);
        $this->assertSame(2, $timeline->fir_snapshot_victims_count);
        $this->assertSame(1, $timeline->fir_snapshot_respondents_count);
        $this->assertSame(0, $timeline->fir_snapshot_complainants_count);
    }

    public function test_pre_existing_legacy_fir_row_keeps_null_snapshot_on_date_typo_edit(): void
    {
        $investigator = User::factory()->investigator()->create();
        $case = CaseModel::factory()->assignedTo($investigator)->create(['complexity_weight' => 4]);
        $case->timeline()->create([
            'date_of_docket' => '2026-01-10',
            'date_fir_submitted' => '2026-02-10',
        ]);

        $this->actingAs($investigator)->put(route('cases.timeline.update', $case), [
            'lock_version' => $case->lock_version,
            'date_of_docket' => '2026-01-10',
            'date_fir_submitted' => '2026-02-11',
        ])->assertRedirect(route('cases.show', $case));

        $timeline = $case->fresh()->timeline;
        $this->assertSame('2026-02-11', $timeline->date_fir_submitted->toDateString());
        $this->assertNull($timeline->fir_snapshot_complexity);
    }

    public function test_import_captures_fir_snapshot_and_default_flag_and_manual_complexity_edit_clears_flag(): void
    {
        Storage::fake();
        $investigator = User::factory()->investigator()->create();

        $file = $this->csv([
            ['Docket No.', 'Title', 'Complexity Weight', 'Date of Docket', 'FIR Submitted', 'Incident Details', 'Victim Name', 'Victim Status', 'Victim Sector', 'Respondent Name', 'Complainant Name'],
            ['IMP-DEF-FIR', 'Defaulted with FIR', '', '2026-02-01', '2026-03-01', 'Details A.', 'Victim One', 'Injured', 'Farmer', 'Resp One', 'Comp One'],
            ['IMP-BAD-FIR', 'Invalid complexity with FIR', 'N/A', '2026-02-01', '2026-03-02', 'Details D.', 'Victim Four', 'Injured', 'Farmer', 'Resp Four', ''],
            ['IMP-EXP-FIR', 'Explicit with FIR', '4', '2026-02-01', '2026-03-05', 'Details B.', 'Victim Two', 'Injured', 'Farmer', 'Resp Two', ''],
            ['IMP-DEF-OPEN', 'Defaulted no FIR', '', '2026-02-01', '', 'Details C.', 'Victim Three', 'Injured', 'Farmer', 'Resp Three', ''],
        ]);

        $this->actingAs($investigator)->post(route('cases.import.preview'), ['file' => $file])->assertOk();
        $this->post(route('cases.import.store'), ['_import_id' => session('case_import.id')])
            ->assertRedirect(route('cases.index'));

        $defFir = CaseModel::where('docket_no', 'IMP-DEF-FIR')->with('timeline')->firstOrFail();
        $badFir = CaseModel::where('docket_no', 'IMP-BAD-FIR')->with('timeline')->firstOrFail();
        $expFir = CaseModel::where('docket_no', 'IMP-EXP-FIR')->with('timeline')->firstOrFail();
        $defOpen = CaseModel::where('docket_no', 'IMP-DEF-OPEN')->with('timeline')->firstOrFail();

        $this->assertSame(3, $defFir->complexity_weight);
        $this->assertTrue($defFir->complexity_defaulted_on_import);
        $this->assertSame(3, $defFir->timeline->fir_snapshot_complexity);
        $this->assertSame(1, $defFir->timeline->fir_snapshot_victims_count);
        $this->assertSame(1, $defFir->timeline->fir_snapshot_respondents_count);
        $this->assertSame(1, $defFir->timeline->fir_snapshot_complainants_count);

        $this->assertSame(3, $badFir->complexity_weight);
        $this->assertTrue($badFir->complexity_defaulted_on_import);

        $this->assertSame(4, $expFir->complexity_weight);
        $this->assertFalse($expFir->complexity_defaulted_on_import);
        $this->assertSame(4, $expFir->timeline->fir_snapshot_complexity);
        $this->assertSame(0, $expFir->timeline->fir_snapshot_complainants_count);

        $this->assertSame(3, $defOpen->complexity_weight);
        $this->assertTrue($defOpen->complexity_defaulted_on_import);
        $this->assertNull($defOpen->timeline->fir_snapshot_complexity);

        // Editing title without changing complexity_weight (even as string '3') preserves complexity_defaulted_on_import = true
        // and rejects mass-assignment tampering.
        $this->put(route('cases.update', $defFir), [
            'lock_version' => $defFir->lock_version,
            'case_title' => 'Updated title only',
            'incident_details' => $defFir->incident_details,
            'source_info' => $defFir->source_info,
            'status' => $defFir->status,
            'complexity_weight' => '3',
            'complexity_defaulted_on_import' => false,
            'is_torture_case' => '',
        ])->assertRedirect(route('cases.show', $defFir));
        $defFir->refresh();
        $this->assertTrue($defFir->complexity_defaulted_on_import);

        // One-time post-import complexity review clears flag AND updates the placeholder FIR snapshot complexity to 4.
        $this->put(route('cases.update', $defFir), [
            'lock_version' => $defFir->lock_version,
            'case_title' => $defFir->case_title,
            'incident_details' => $defFir->incident_details,
            'source_info' => $defFir->source_info,
            'status' => $defFir->status,
            'complexity_weight' => 4,
            'is_torture_case' => '',
        ])->assertRedirect(route('cases.show', $defFir));
        $defFir->refresh()->load('timeline');
        $this->assertFalse($defFir->complexity_defaulted_on_import);
        $this->assertSame(4, $defFir->timeline->fir_snapshot_complexity);

        // Subsequent complexity edit (4 -> 5) keeps the reviewed FIR snapshot frozen at 4.
        $this->put(route('cases.update', $defFir), [
            'lock_version' => $defFir->lock_version,
            'case_title' => $defFir->case_title,
            'incident_details' => $defFir->incident_details,
            'source_info' => $defFir->source_info,
            'status' => $defFir->status,
            'complexity_weight' => 5,
            'is_torture_case' => '',
        ])->assertRedirect(route('cases.show', $defFir));
        $this->assertSame(4, $defFir->fresh()->timeline->fir_snapshot_complexity);

        // CLI --exclude-import-defaults keeps the reviewed IMP-DEF-FIR (complexity 4) and excludes unreviewed IMP-BAD-FIR.
        Artisan::call('cases:profile-sensitivity', [
            '--from' => '2026-03-01',
            '--to' => '2026-03-31',
            '--exclude-import-defaults' => true,
            '--json' => true,
        ]);
        $cli = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(2, $cli['eligible']);
        $this->assertSame(0, $cli['provenance']['import_default_count']);
        $this->assertSame([4], array_column($cli['complexity_groups'], 'weight'));
    }

    public function test_migration_is_reversible_without_backfilling_existing_rows(): void
    {
        $migration = require database_path('migrations/2026_12_27_000000_add_fir_profile_snapshots_and_import_default_flag.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('cases', 'complexity_defaulted_on_import'));
        $this->assertFalse(Schema::hasColumn('case_timelines', 'fir_snapshot_complexity'));

        $investigator = User::factory()->investigator()->create();
        $legacy = CaseModel::factory()->assignedTo($investigator)->create(['complexity_weight' => 4]);
        $legacy->timeline()->create(['date_of_docket' => '2026-01-01', 'date_fir_submitted' => '2026-02-01']);

        $migration->up();
        $this->assertTrue(Schema::hasColumn('cases', 'complexity_defaulted_on_import'));
        $this->assertTrue(Schema::hasColumn('case_timelines', 'fir_snapshot_complexity'));

        $legacy->refresh()->load('timeline');
        $this->assertFalse($legacy->complexity_defaulted_on_import);
        $this->assertNull($legacy->timeline->fir_snapshot_complexity);
        $this->assertNull($legacy->timeline->fir_snapshot_victims_count);
    }
}

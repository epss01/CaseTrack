<?php

namespace Tests\Feature;

use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Models\Victim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CaseProfileSensitivityCommandTest extends TestCase
{
    use RefreshDatabase;

    private function seedCase(User $owner, string $docket, int $weight, string $docketDate, string $firDate): CaseModel
    {
        $case = CaseModel::factory()->assignedTo($owner)->create([
            'docket_no' => $docket,
            'case_title' => 'Confidential Title '.$docket,
            'complexity_weight' => $weight,
        ]);
        CaseTimeline::create([
            'case_id' => $case->id,
            'date_of_docket' => $docketDate,
            'date_fir_submitted' => $firDate,
        ]);
        Victim::factory()->create(['case_id' => $case->id, 'name' => 'Secret Victim '.$docket]);

        return $case;
    }

    public function test_sensitivity_command_outputs_aggregates_without_pii_in_text_and_json(): void
    {
        $ana = User::factory()->investigator()->create(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $ben = User::factory()->investigator()->create(['first_name' => 'Ben', 'last_name' => 'Santos']);

        for ($i = 1; $i <= 5; $i++) {
            $this->seedCase($ana, "SENS-A-$i", 1, '2026-03-01', '2026-03-05');
            $this->seedCase($ana, "SENS-B-$i", 2, '2026-02-15', '2026-03-10');
            $this->seedCase($ana, "SENS-C-$i", 4, '2026-01-15', '2026-03-20');
            $this->seedCase($ben, "SENS-D-$i", 5, '2025-11-01', '2026-03-25');
        }

        // Soft-deleted case must not enter CLI counts.
        $this->seedCase($ben, 'SENS-DEL-1', 5, '2025-11-01', '2026-03-25')->delete();

        $textExit = Artisan::call('cases:profile-sensitivity', ['--from' => '2026-03-01', '--to' => '2026-03-31']);
        $this->assertSame(0, $textExit);
        $rawText = Artisan::output();
        $this->assertStringContainsString('Fit k = 2', $rawText);
        $this->assertStringContainsString('Fit k = 3', $rawText);
        $this->assertStringContainsString('Fit k = 4', $rawText);
        $this->assertStringContainsString('Leave-longest-out (k = 3)', $rawText);
        $this->assertStringContainsString('By complexity (1–5)', $rawText);
        foreach (['SENS-', 'Confidential Title', 'Secret Victim', 'Ana Cruz', 'Ben Santos'] as $pii) {
            $this->assertStringNotContainsString($pii, $rawText);
        }

        $exitCode = Artisan::call('cases:profile-sensitivity', [
            '--from' => '2026-03-01',
            '--to' => '2026-03-31',
            '--json' => true,
        ]);
        $this->assertSame(0, $exitCode);
        $rawJson = Artisan::output();
        foreach (['SENS-', 'Confidential Title', 'Secret Victim', 'Ana Cruz', 'Ben Santos'] as $pii) {
            $this->assertStringNotContainsString($pii, $rawJson);
        }

        $decoded = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(20, $decoded['eligible']);
        $this->assertSame('office_wide', $decoded['scope']);
        $this->assertCount(3, $decoded['fits'][3]['groups']);
        $this->assertSame(5, $decoded['leave_longest_out']['omitted_count']);

        // Investigator scoping limits the cohort to that investigator's cases.
        $scopedExit = Artisan::call('cases:profile-sensitivity', [
            '--from' => '2026-03-01',
            '--to' => '2026-03-31',
            '--investigator' => (string) $ana->id,
            '--json' => true,
        ]);
        $this->assertSame(0, $scopedExit);
        $scoped = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(15, $scoped['eligible']);
        $this->assertSame('investigator', $scoped['scope']);
        $this->assertSame(0, $scoped['provenance']['snapshot_count']);
        $this->assertSame(15, $scoped['provenance']['current_fallback_count']);

        // --exclude-import-defaults omits cases flagged with complexity_defaulted_on_import = true.
        $defaulted = CaseModel::where('docket_no', 'SENS-D-1')->firstOrFail();
        $defaulted->complexity_defaulted_on_import = true;
        $defaulted->save();

        $exclExit = Artisan::call('cases:profile-sensitivity', [
            '--from' => '2026-03-01',
            '--to' => '2026-03-31',
            '--exclude-import-defaults' => true,
            '--json' => true,
        ]);
        $this->assertSame(0, $exclExit);
        $excl = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($excl['excluded_import_defaults']);
        $this->assertSame(19, $excl['eligible']);
        $this->assertSame(0, $excl['provenance']['import_default_count']);
    }

    public function test_sensitivity_command_rejects_invalid_dates_and_non_investigators(): void
    {
        $admin = User::factory()->admin()->create();

        $this->artisan('cases:profile-sensitivity', ['--from' => '2026-03-31', '--to' => '2026-03-01'])
            ->assertExitCode(2);

        $this->artisan('cases:profile-sensitivity', ['--from' => '0'])
            ->assertExitCode(2);

        $this->artisan('cases:profile-sensitivity', ['--investigator' => (string) $admin->id])
            ->assertExitCode(2);
    }
}

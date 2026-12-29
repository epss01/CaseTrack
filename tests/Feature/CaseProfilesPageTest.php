<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\Complainant;
use App\Models\Respondent;
use App\Models\User;
use App\Models\Victim;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CaseProfilesPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_insufficient_profiles_keep_counts_and_offer_period_correction(): void
    {
        $actor = User::factory()->investigator()->create();
        $this->actingAs($actor)->get(route('reports.case-profiles'))->assertOk()
            ->assertSee('Not enough eligible cases')->assertSee('At least 15 eligible cases are needed.')
            ->assertSee('Change period')->assertSee('href="#from"', false);
    }

    private const URL = '/reports/analytics/case-profiles';

    private const PERIOD = '?from=2026-03-01&to=2026-03-31';

    private function submission(User $owner, int $weight, string $docket, ?string $fir): CaseModel
    {
        $case = CaseModel::factory()->assignedTo($owner)->create(['complexity_weight' => $weight]);
        CaseTimeline::create(['case_id' => $case->id, 'date_of_docket' => $docket, 'date_fir_submitted' => $fir]);

        return $case;
    }

    public function test_only_authorized_cases_affect_fit_or_exclusions_and_drill_down(): void
    {
        $owner = User::factory()->investigator()->create();
        $other = User::factory()->investigator()->create();
        $this->actingAs($owner);
        $empty = $this->get(self::URL.self::PERIOD)->assertOk()->viewData('report');
        $hidden = $this->submission($other, 1, '2026-02-01', '2026-03-01');
        $this->assertSame($empty, $this->get(self::URL.self::PERIOD)->viewData('report'));
        for ($i = 0; $i < 5; $i++) {
            $sameDay = $this->submission($owner, 1, '2026-03-01', '2026-03-01');
            $this->submission($owner, 3, '2026-02-28', '2026-03-01');
            $many = $this->submission($owner, 5, '2026-02-01', '2026-03-31');
            foreach ([Victim::class, Respondent::class, Complainant::class] as $model) {
                $model::factory()->create(['case_id' => $many->id, 'name' => 'Private party']);
            }
        }
        $this->submission($owner, 0, '2026-02-01', '2026-03-01');
        $this->submission($owner, 2, '2026-04-01', '2026-03-31');
        $this->submission($owner, 2, '2026-01-01', '2026-04-01');
        $this->submission($owner, 2, '2026-01-01', null);
        $this->submission($owner, 2, '2026-01-01', '2026-03-01')->delete();
        CaseModel::factory()->assignedTo($owner)->create();
        $page = $this->get(self::URL.self::PERIOD)->assertOk()
            ->assertSee(route('reports.show', $sameDay))->assertDontSee($hidden->docket_no)->assertDontSee('Private party');
        $report = $page->viewData('report');
        $this->assertSame(17, $report['submitted']);
        $this->assertSame(15, $report['eligible']);
        $this->assertEquals([5, 3, 58], $report['profiles'][2]['means']);
        $this->assertEquals([1, 0, 0], $report['profiles'][0]['means']);
        $hidden->update(['complexity_weight' => 4]);
        $this->assertSame($report, $this->get(self::URL.self::PERIOD)->viewData('report'));
        $this->assertSame(0, AuditLog::count());
        $this->get(route('reports.show', $hidden))->assertForbidden();
        $this->get(route('reports.show', $sameDay))->assertOk();

        $this->actingAs(User::factory()->supervisor()->create());
        $supervisor = $this->get(self::URL.self::PERIOD)->assertOk()->viewData('report');
        $this->assertSame(18, $supervisor['submitted']);
        $this->get(route('reports.show', $hidden))->assertOk();
    }

    public function test_phase_one_header_period_small_cohort_fallback_excluded_links_and_role_columns(): void
    {
        $investigator = User::factory()->investigator()->create(['office_region' => 'Region VIII']);
        $other = User::factory()->investigator()->create();
        $fast = $this->submission($investigator, 3, '2026-03-20', '2026-03-25');
        $slow = $this->submission($investigator, 3, '2025-10-01', '2026-03-25');
        $reversed = $this->submission($investigator, 2, '2026-04-01', '2026-03-25');
        $otherCase = $this->submission($other, 4, '2026-02-01', '2026-03-25');
        $otherExcluded = $this->submission($other, 2, '2026-04-02', '2026-03-25');
        $fast->update(['is_torture_case' => true]);
        $slow->update(['is_torture_case' => null]);

        $this->actingAs($investigator)->get(self::URL)->assertOk()
            ->assertSee('Region VIII')
            ->assertSee(today()->startOfYear()->translatedFormat('d M Y'))
            ->assertSee(today()->translatedFormat('d M Y'))
            ->assertDontSee('Clear filters');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $periodResponse = $this->get(self::URL.self::PERIOD)->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Investigator view skips eager-loading investigator and must not lazy-load users per case.
        $userQueries = array_filter($queries, static fn ($q) => str_contains($q['query'], 'from "users"'));
        $this->assertCount(0, $userQueries);

        $periodResponse
            ->assertSee('01 Mar 2026')
            ->assertSee('31 Mar 2026')
            ->assertSee('Clear filters')
            ->assertSee('Constant measurement in this period:')
            ->assertSee('Eligible FIR submissions')
            ->assertSee('Inspect excluded submissions (1)')
            ->assertSee('Torture case')
            ->assertSee('Torture: Unknown')
            ->assertSee($reversed->docket_no)
            ->assertSee(route('cases.show', $slow))
            ->assertSee('data-case-drawer', false)
            ->assertSee('&gt;120d', false)
            ->assertSee('Over 120 days')
            ->assertSeeInOrder([$slow->docket_no, $fast->docket_no])
            ->assertDontSee($otherCase->docket_no)
            ->assertDontSee($otherExcluded->docket_no)
            ->assertDontSee('<th scope="col">Investigator</th>', false);

        // When 1..14 eligible cases exist, the cohort row sits inside <tbody> with no orphaned <tfoot>.
        $dom = new \DOMDocument;
        @$dom->loadHTML($periodResponse->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//table[contains(@class,"table-data--metrics")]/tbody/tr')->length);
        $this->assertSame(0, $xpath->query('//table[contains(@class,"table-data--metrics")]/tfoot')->length);
        $this->assertSame(1, $xpath->query('//table[@aria-label="Summary of all eligible cases"]')->length);

        $this->actingAs(User::factory()->supervisor()->create())
            ->get(self::URL.self::PERIOD)
            ->assertOk()
            ->assertSee('<th scope="col">Investigator</th>', false)
            ->assertSee('Inspect excluded submissions (2)')
            ->assertSee($otherCase->docket_no)
            ->assertSee($otherExcluded->docket_no);
    }

    public function test_large_lists_cap_and_expand_safely_for_eligible_profiles_and_excluded(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $owner = User::factory()->investigator()->create();
        for ($i = 1; $i <= 55; $i++) {
            $case = CaseModel::factory()->assignedTo($owner)->create([
                'docket_no' => sprintf('CHR-2026-%03d', $i),
                'complexity_weight' => 1,
            ]);
            CaseTimeline::create([
                'case_id' => $case->id,
                'date_of_docket' => '2026-03-01',
                'date_fir_submitted' => '2026-03-02',
            ]);
        }
        // Add two more distinct clusters (>=3 each) so K-means fits 3 profiles with Profile 1 > 50 rows.
        for ($i = 1; $i <= 4; $i++) {
            $this->submission($owner, 3, '2026-02-15', '2026-03-10');
            $this->submission($owner, 5, '2026-01-01', '2026-03-25');
        }
        for ($i = 1; $i <= 22; $i++) {
            $bad = CaseModel::factory()->assignedTo($owner)->create([
                'docket_no' => sprintf('BAD-2026-%03d', $i),
                'complexity_weight' => 2,
            ]);
            CaseTimeline::create([
                'case_id' => $bad->id,
                'date_of_docket' => '2026-04-01',
                'date_fir_submitted' => '2026-03-15',
            ]);
        }

        $this->actingAs($supervisor)->get(self::URL.self::PERIOD.'&ignored=evil')->assertOk()
            ->assertSee('Showing the 50 longest-duration cases of 55.')
            ->assertSee('Show all 55 cases')
            ->assertSee('CHR-2026-001')
            ->assertDontSee('CHR-2026-055')
            ->assertSee('Showing the first 20 of 22 excluded submissions.')
            ->assertSee('BAD-2026-001')
            ->assertDontSee('BAD-2026-022')
            ->assertDontSee('ignored=evil');

        $this->get(self::URL.self::PERIOD.'&expand=1')->assertOk()
            ->assertSee('id="profile-1-cases" open', false)
            ->assertDontSee('Showing the 50 longest-duration cases of 55.')
            ->assertSee('CHR-2026-055');

        $this->get(self::URL.self::PERIOD.'&expand=excluded')->assertOk()
            ->assertSee('id="excluded-submissions" open', false)
            ->assertSee('BAD-2026-022');

        // Malformed or out-of-range expand parameters degrade safely.
        $this->get(self::URL.self::PERIOD.'&expand=99')->assertOk()->assertDontSee('CHR-2026-055');
        $this->get(self::URL.self::PERIOD.'&expand[]=1')->assertOk()->assertDontSee('CHR-2026-055');
    }

    public function test_phase_two_overview_cards_and_common_axis_range_chart_handle_below_and_above_statutory_mark(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $owner = User::factory()->investigator()->create();

        // Cohort 1: max 58 days (< 80) -> statutoryMark should be null.
        for ($i = 0; $i < 5; $i++) {
            $this->submission($owner, 1, '2026-03-01', '2026-03-01');
            $this->submission($owner, 3, '2026-02-20', '2026-03-02');
            $this->submission($owner, 5, '2026-02-01', '2026-03-31');
        }

        $shortResponse = $this->actingAs($supervisor)->get(self::URL.self::PERIOD)->assertOk()
            ->assertSee('Shortest FIR duration')
            ->assertSee('Mid-range FIR duration')
            ->assertSee('Longest FIR duration')
            ->assertSee('Days to FIR spread across profiles')
            ->assertSee('data-ct-chart="profile-range"', false)
            ->assertSee('data-profile-jump="profile-1-cases"', false)
            ->assertSee('in Profile 1')
            ->assertSee('in Profile 2')
            ->assertSee('in Profile 3')
            ->assertSee('vs. all eligible')
            ->assertSee('profile-range-fallback', false)
            ->assertSee('The dashed line marks the cohort average (22.7 days).')
            ->assertSee('finished within 58 days, below the 120-day statutory milestone.')
            ->assertDontSee('data-ct-chart="profile-metric"', false)
            ->assertDontSee('120-day mark')
            ->assertDontSee('profile-overview-card__alert', false);

        $dom = new \DOMDocument;
        @$dom->loadHTML($shortResponse->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//div[contains(@class,"row") and @aria-label="Profile overview"]')->length);
        $host = $xpath->query('//*[@data-ct-chart="profile-range"]')->item(0);
        $this->assertNotNull($host);
        $payload = json_decode($host->attributes->getNamedItem('data-chart-payload')->nodeValue, true, 512, JSON_THROW_ON_ERROR);
        $this->assertNull($payload['statutoryMark']);
        $this->assertSame([[0, 0], [10, 10], [58, 58]], $payload['ranges']);
        $this->assertSame([5, 5, 5], $payload['counts']);

        // Boundary cohort: max 95 days (80 <= max <= 120) -> statutoryMark=120, axisMax=130, over120=[0,0,0].
        for ($i = 0; $i < 5; $i++) {
            $this->submission($owner, 1, '2026-05-01', '2026-05-06');
            $this->submission($owner, 3, '2026-04-01', '2026-05-11');
            $this->submission($owner, 5, '2026-02-05', '2026-05-11');
        }
        $boundaryResponse = $this->get(self::URL.'?from=2026-05-01&to=2026-05-31')->assertOk()
            ->assertSee('120-day mark')
            ->assertDontSee('profile-overview-card__alert', false);
        $domBound = new \DOMDocument;
        @$domBound->loadHTML($boundaryResponse->getContent());
        $hostBound = (new \DOMXPath($domBound))->query('//*[@data-ct-chart="profile-range"]')->item(0);
        $payloadBound = json_decode($hostBound->attributes->getNamedItem('data-chart-payload')->nodeValue, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(120, $payloadBound['statutoryMark']);
        $this->assertSame(130, $payloadBound['axisMax']);
        $this->assertSame([0, 0, 0], $payloadBound['over120']);

        // Add slow cases (140 days > 120) -> statutoryMark=120 and alert class rendered.
        for ($i = 0; $i < 5; $i++) {
            $this->submission($owner, 1, '2026-04-01', '2026-04-05');
            $this->submission($owner, 3, '2026-03-01', '2026-04-15');
            $this->submission($owner, 5, '2025-11-26', '2026-04-15');
        }

        $longResponse = $this->get(self::URL.'?from=2026-04-01&to=2026-04-30')->assertOk()
            ->assertSee('120-day mark')
            ->assertSee('120-day statutory FIR milestone.')
            ->assertSee('profile-overview-card__alert', false);

        $domLong = new \DOMDocument;
        @$domLong->loadHTML($longResponse->getContent());
        $xpathLong = new \DOMXPath($domLong);
        $hostLong = $xpathLong->query('//*[@data-ct-chart="profile-range"]')->item(0);
        $payloadLong = json_decode($hostLong->attributes->getNamedItem('data-chart-payload')->nodeValue, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(120, $payloadLong['statutoryMark']);
        $this->assertSame([0, 0, 5], $payloadLong['over120']);
        $this->assertGreaterThanOrEqual(140, $payloadLong['axisMax']);

        // Zero-day equal-means cohort (clustered on complexity): axisMax=4, rank labels suppressed, "Same as all eligible".
        for ($i = 0; $i < 5; $i++) {
            $this->submission($owner, 1, '2026-06-10', '2026-06-10');
            $this->submission($owner, 3, '2026-06-10', '2026-06-10');
            $this->submission($owner, 5, '2026-06-10', '2026-06-10');
        }
        $zeroResponse = $this->get(self::URL.'?from=2026-06-01&to=2026-06-30')->assertOk()
            ->assertSee('Same as all eligible')
            ->assertSee('finished within 0 days, below the 120-day statutory milestone.')
            ->assertDontSee('Shortest FIR duration')
            ->assertDontSee('Mid-range FIR duration')
            ->assertDontSee('Longest FIR duration');
        $domZero = new \DOMDocument;
        @$domZero->loadHTML($zeroResponse->getContent());
        $hostZero = (new \DOMXPath($domZero))->query('//*[@data-ct-chart="profile-range"]')->item(0);
        $payloadZero = json_decode($hostZero->attributes->getNamedItem('data-chart-payload')->nodeValue, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(4, $payloadZero['axisMax']);
        $this->assertSame([[0, 0], [0, 0], [0, 0]], $payloadZero['ranges']);
    }

    public function test_phase_three_supervisor_investigator_filter_and_breakdown_enforce_isolation(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $admin = User::factory()->admin()->create();
        $ana = User::factory()->investigator()->create(['first_name' => 'Ana', 'last_name' => 'Cruz']);
        $ben = User::factory()->investigator()->create(['first_name' => 'Ben', 'last_name' => 'Santos', 'is_active' => false]);

        // Ana owns 5 fast + 5 mid + 1 slow; deactivated Ben owns 4 slow (>120d) + 1 excluded.
        for ($i = 0; $i < 5; $i++) {
            $this->submission($ana, 1, '2026-03-01', '2026-03-05');
            $this->submission($ana, 3, '2026-02-01', '2026-03-10');
        }
        $this->submission($ana, 5, '2025-10-15', '2026-03-20');
        for ($i = 0; $i < 4; $i++) {
            $this->submission($ben, 5, '2025-10-10', '2026-03-25');
        }
        $benExcluded = $this->submission($ben, 2, '2026-04-05', '2026-03-25');

        // Office-wide supervisor view shows investigator dropdown (including deactivated Ben) and single valid breakdown table.
        $officeResponse = $this->actingAs($supervisor)->get(self::URL.self::PERIOD)->assertOk()
            ->assertSee('Filter case profiles')
            ->assertSee('Cases by investigator across profiles')
            ->assertSee('Investigator identity is never used to compute clusters.')
            ->assertSee('Ben Santos')
            ->assertSee('Ana Cruz')
            ->assertSeeInOrder(['Ben Santos', 'Ana Cruz'])
            ->assertSee('investigator_id='.$ben->id, false);

        $dom = new \DOMDocument;
        @$dom->loadHTML($officeResponse->getContent());
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//*[@id="investigator-breakdown-title"]')->length);
        $this->assertSame(0, $xpath->query('//table//section')->length);

        // Empty investigator_id returns office-wide 200 OK; default-date investigator filter shows Clear filters.
        $this->get(self::URL.self::PERIOD.'&investigator_id=')->assertOk()
            ->assertSee('Cases by investigator across profiles');
        $this->get(self::URL.'?investigator_id='.$ben->id)->assertOk()
            ->assertSee('Clear filters')
            ->assertSee('Investigator: Ben Santos');

        // Filtering by deactivated Ben scopes eligible + excluded strictly to Ben and hides redundant breakdown/column.
        $this->get(self::URL.self::PERIOD.'&investigator_id='.$ben->id)->assertOk()
            ->assertSee('Office-wide')
            ->assertSee('Ben Santos')
            ->assertSee('Investigator: Ben Santos')
            ->assertSee('4 of 5 FIR submissions eligible')
            ->assertSee($benExcluded->docket_no)
            ->assertDontSee('Cases by investigator across profiles')
            ->assertDontSee('<th scope="col">Investigator</th>', false);

        // Non-investigator IDs (Admin, Supervisor), non-integers, invalid array items, and nested arrays fail cleanly.
        foreach ([$admin->id, $supervisor->id, 'abc'] as $invalid) {
            $this->from(self::URL)->get(self::URL.'?investigator_id='.$invalid)
                ->assertRedirect(self::URL)->assertSessionHasErrors('investigator_id');
        }
        $this->from(self::URL)->get(self::URL.'?investigator_id[]='.$admin->id)
            ->assertRedirect(self::URL)->assertSessionHasErrors('investigator_id');
        $this->from(self::URL)->get(self::URL.'?investigator_id[0][]=1')
            ->assertRedirect(self::URL)->assertSessionHasErrors('investigator_id');

        // Multi-select of valid investigators is supported.
        $this->get(self::URL.self::PERIOD.'&investigator_id[]='.$ana->id.'&investigator_id[]='.$ben->id)
            ->assertOk()
            ->assertSee('Investigator: Ana Cruz')
            ->assertSee('Investigator: Ben Santos');

        // Investigator with >=15 fitted cases never sees dropdown/breakdown, never lazy-loads users, and ignores investigator_id.
        for ($i = 0; $i < 4; $i++) {
            $this->submission($ana, 5, '2025-10-12', '2026-03-22');
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        $invResponse = $this->actingAs($ana)->get(self::URL.self::PERIOD.'&investigator_id='.$ben->id)->assertOk();
        $invQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, array_filter($invQueries, static fn ($q) => str_contains($q['query'], 'from "users"')));
        $this->assertSame([], $invResponse->viewData('report')['investigator_breakdown']);
        $invResponse
            ->assertSee('15 of 15 FIR submissions eligible')
            ->assertDontSee('Ben Santos')
            ->assertDontSee($benExcluded->docket_no)
            ->assertDontSee('Cases by investigator across profiles')
            ->assertDontSee('id="investigator_id"', false);

        $this->get(self::URL.self::PERIOD.'&investigator_id='.$admin->id)->assertOk()
            ->assertSee('15 of 15 FIR submissions eligible');

        // Expand links preserve investigator_id when Supervisor filters to one investigator with >50 cases.
        for ($i = 1; $i <= 52; $i++) {
            $this->submission($ben, 2, '2026-07-01', '2026-07-05');
        }
        $this->actingAs($supervisor)->get(self::URL.'?from=2026-07-01&to=2026-07-31&investigator_id='.$ben->id)->assertOk()
            ->assertSee('Showing the 50 longest-duration cases of 52.')
            ->assertSee('investigator_id='.$ben->id.'&amp;expand=eligible', false);
    }

    public function test_phase_four_view_toggle_complexity_grouping_and_automatic_fallback(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $owner = User::factory()->investigator()->create();

        // 4 eligible cases across two complexity scores (< 15 -> automatic fallback) + 1 excluded.
        $this->submission($owner, 2, '2026-03-01', '2026-03-11');
        $this->submission($owner, 2, '2026-03-01', '2026-03-21');
        $this->submission($owner, 5, '2025-11-01', '2026-03-21');
        $this->submission($owner, 5, '2026-03-01', '2026-03-31');
        $this->submission($owner, 2, '2026-04-05', '2026-03-21');

        // Default profiles view falls back automatically to Complexity 1-5 under Eligible FIR submissions.
        $this->actingAs($supervisor)->get(self::URL.self::PERIOD)->assertOk()
            ->assertSee('Case profiles (K-means)')
            ->assertSee('By complexity (1–5)')
            ->assertSee('automatic fallback grouped by recorded complexity (1–5)')
            ->assertSee('Complexity 2')
            ->assertSee('Complexity 5');

        // Explicit complexity view shows dedicated By complexity (1-5) comparison, excluded disclosure, and Cases by complexity.
        $this->get(self::URL.self::PERIOD.'&view=complexity')->assertOk()
            ->assertSee('id="complexity-comparison-title"', false)
            ->assertSee('Cases by complexity')
            ->assertSee('No clustering is applied in this view.')
            ->assertSee('name="view" value="complexity"', false)
            ->assertSee('Excluded submissions')
            ->assertSee('Inspect excluded submissions (1)')
            ->assertDontSee('id="profile-comparison-title"', false);

        // Investigator isolation in view=complexity: zero users queries and never leaks colleagues.
        $other = User::factory()->investigator()->create();
        $otherCase = $this->submission($other, 4, '2026-03-01', '2026-03-15');
        DB::flushQueryLog();
        DB::enableQueryLog();
        $invComplexity = $this->actingAs($owner)->get(self::URL.self::PERIOD.'&view=complexity&investigator_id='.$other->id)->assertOk();
        $invQueries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(0, array_filter($invQueries, static fn ($q) => str_contains($q['query'], 'from "users"')));
        $invComplexity->assertDontSee($otherCase->docket_no)->assertSee('Complexity 2');

        // Malformed view param falls back safely to profiles mode.
        $this->actingAs($supervisor)->get(self::URL.self::PERIOD.'&view=invalid')->assertOk()
            ->assertSee('id="profile-comparison-title"', false);
        $this->get(self::URL.self::PERIOD.'&view[]=complexity')->assertOk()
            ->assertSee('id="profile-comparison-title"', false);

        // Outlier-blocked cohort (15 cases: 13 identical + 2 isolated) discloses isolated range and falls back with singular grammar.
        for ($i = 0; $i < 13; $i++) {
            $this->submission($owner, 3, '2026-08-10', '2026-08-10');
        }
        $this->submission($owner, 1, '2026-08-01', '2026-08-10');
        $this->submission($owner, 5, '2026-05-01', '2026-08-10');

        $this->get(self::URL.'?from=2026-08-01&to=2026-08-31')->assertOk()
            ->assertSee('Extreme or isolated values caused every fit to include a profile with fewer than three cases.')
            ->assertSee('Isolated cases in the best unconstrained fit (2 cases) spanned 9–101 days to FIR.')
            ->assertSee('Complexity 1 · 1 case')
            ->assertSee('Complexity 3 · 13 cases')
            ->assertSee('Complexity 5 · 1 case');
    }

    public function test_phase_five_provenance_banners_report_snapshots_fallbacks_and_import_defaults(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $owner = User::factory()->investigator()->create();

        // All-snapshotted cohort in September.
        $snapCase = CaseModel::factory()->assignedTo($owner)->create(['complexity_weight' => 5]);
        $snapCase->complexity_defaulted_on_import = true;
        $snapCase->save();
        $snapTimeline = new CaseTimeline;
        $snapTimeline->forceFill([
            'case_id' => $snapCase->id,
            'date_of_docket' => '2026-09-01',
            'date_fir_submitted' => '2026-09-10',
            'fir_snapshot_complexity' => 3,
            'fir_snapshot_victims_count' => 1,
            'fir_snapshot_respondents_count' => 1,
            'fir_snapshot_complainants_count' => 0,
        ])->save();

        $this->actingAs($supervisor)->get(self::URL.'?from=2026-09-01&to=2026-09-30')->assertOk()
            ->assertSee('Grouped by FIR submission date using frozen FIR-time complexity and party snapshots.')
            ->assertSee('1 of 1 eligible case still carries an unedited import-default complexity of 3.')
            ->assertSee('Complexity 3 · 1 case');

        // Add one pre-snapshot fallback case with import default -> mixed provenance (singular fallback verb) + plural default notice.
        $legacyCase = $this->submission($owner, 3, '2026-09-01', '2026-09-12');
        $legacyCase->complexity_defaulted_on_import = true;
        $legacyCase->save();

        $this->get(self::URL.'?from=2026-09-01&to=2026-09-30')->assertOk()
            ->assertSee('1 of 2 eligible cases used FIR-time snapshots; 1 predated snapshot tracking and uses current records.')
            ->assertSee('2 of 2 eligible cases still carry an unedited import-default complexity of 3.');
    }

    public function test_role_middleware_and_date_validation(): void
    {
        $this->get(self::URL)->assertRedirect(route('login'));
        foreach ([User::factory()->admin(), User::factory()->withRole('Records Clerk')] as $factory) {
            $this->actingAs($factory->create())->get(self::URL)->assertForbidden();
        }
        $this->actingAs(User::factory()->investigator()->create());
        $this->from(self::URL)->get(self::URL.'?from=2026-03-01&to=2026-02-01')
            ->assertRedirect(self::URL)
            ->assertSessionHasErrors('to');
        $this->get(self::URL)->assertOk()
            ->assertSee('The filter values above could not be applied.')
            ->assertSee('id="profile-filters" class="collapse show"', false)
            ->assertSee('aria-invalid="true"', false);
        $this->get(self::URL.'?from=2026-02-30')->assertSessionHasErrors('from');
        $this->get(self::URL)->assertOk()->assertViewHas('from', today()->startOfYear()->toDateString())
            ->assertViewHas('to', today()->toDateString());
    }
}

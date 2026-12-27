<?php

namespace Tests\Unit;

use App\Models\CaseTimeline;
use App\Services\CaseDeadlineService;
use App\Services\CaseProfileService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class CaseProfileServiceTest extends TestCase
{
    private function cases(array $vectors): array
    {
        $cases = [];
        foreach ($vectors as [$weight, $parties, $days]) {
            $id = count($cases) + 1;
            $cases[] = (object) ['id' => $id, 'docket_no' => "TEST-$id", 'complexity_weight' => $weight,
                'victims_count' => $parties, 'complainants_count' => 0, 'respondents_count' => 0,
                'timeline' => new CaseTimeline(['date_of_docket' => '2026-01-01',
                    'date_fir_submitted' => CarbonImmutable::parse('2026-01-01')->addDays($days)])];
        }

        return $cases;
    }

    public function test_three_groups_reproduce_memberships_means_and_constant_dimensions(): void
    {
        $vectors = [];
        foreach ([0, 10, 20] as $base) {
            foreach ([0, 0, 0, 0, 1] as $offset) {
                $vectors[] = [3, 0, $base + $offset];
            }
        }
        $cases = $this->cases($vectors);
        $service = new CaseProfileService(new CaseDeadlineService);
        $report = $service->report($cases);
        $this->assertSame($report, $service->report(array_reverse($cases)));
        $this->assertEquals([3, 0, 10.2], $report['cohort']);
        $this->assertEquals([3.0, 0.0, 10.0], $report['cohort_stats']['medians']);
        $this->assertSame([[3, 3], [0, 0], [0, 21]], $report['cohort_stats']['ranges']);
        $this->assertSame(0, $report['cohort_stats']['over_120_count']);
        $this->assertSame([
            ['axis' => 0, 'label' => 'Complexity (1–5)', 'value' => 3],
            ['axis' => 1, 'label' => 'Party records', 'value' => 0],
        ], $report['constant_axes']);
        foreach ($report['profiles'] as $index => $profile) {
            $firstId = 5 * $index + 1;
            $this->assertSame(
                [$firstId + 4, $firstId, $firstId + 1, $firstId + 2, $firstId + 3],
                array_column($profile['members'], 'id')
            );
            $this->assertEquals([3, 0, 10 * $index + 0.2], $profile['means']);
            $this->assertEquals([3.0, 0.0, (float) (10 * $index)], $profile['stats']['medians']);
            $this->assertSame([[3, 3], [0, 0], [10 * $index, 10 * $index + 1]], $profile['stats']['ranges']);
        }
        $this->assertCount(3, $report['profiles']);
    }

    public function test_thresholds_and_exclusions(): void
    {
        $service = new CaseProfileService(new CaseDeadlineService);
        $cases = $this->cases(array_fill(0, 15, [3, 0, 0]));
        $this->assertStringContainsString('distinct', $service->report($cases)['reason']);
        $cases[0]->complexity_weight = 1;
        $cases[1]->complexity_weight = 5;
        $outlierReport = $service->report($cases);
        $this->assertStringContainsString('fewer than three cases', $outlierReport['reason']);
        $this->assertCount(2, $outlierReport['outlier_cases']);
        $this->assertSame([1, 2], array_column($outlierReport['outlier_cases'], 'id'));
        $cases[0]->timeline->date_of_docket = null;
        $cases[1]->timeline->date_fir_submitted = '2025-12-31';
        $cases[2]->complexity_weight = 0;
        $withoutFir = (object) [
            'id' => 99,
            'docket_no' => 'NO-FIR',
            'complexity_weight' => 3,
            'victims_count' => 0,
            'complainants_count' => 0,
            'respondents_count' => 0,
            'timeline' => new CaseTimeline(['date_of_docket' => '2026-01-01', 'date_fir_submitted' => null]),
        ];
        $report = $service->report([...$cases, $withoutFir]);
        $this->assertSame(12, $report['eligible']);
        $this->assertSame([1, 1, 1], array_values($report['excluded']));
        $this->assertCount(3, $report['excluded_cases']);
        $this->assertCount(12, $report['eligible_cases']);
        $this->assertSame(15, $report['submitted']);
        $this->assertStringContainsString('15 eligible cases', $report['reason']);
    }

    public function test_over_120_day_counts_and_member_sorting_use_exact_statutory_boundary(): void
    {
        $vectors = [];
        for ($i = 0; $i < 5; $i++) {
            $vectors[] = [1, 1, 10];
            $vectors[] = [3, 2, 120];
            $vectors[] = [5, 3, 121 + $i];
        }
        $report = (new CaseProfileService(new CaseDeadlineService))->report($this->cases($vectors));

        $this->assertSame(5, $report['cohort_stats']['over_120_count']);
        $this->assertSame(0, $report['profiles'][0]['stats']['over_120_count']);
        $this->assertSame(0, $report['profiles'][1]['stats']['over_120_count']);
        $this->assertSame(5, $report['profiles'][2]['stats']['over_120_count']);
        $this->assertSame([125, 124, 123, 122, 121], array_map(
            static fn ($member) => $member['values'][2],
            $report['profiles'][2]['members']
        ));
    }

    public function test_even_count_medians_handle_whole_and_half_values(): void
    {
        $report = (new CaseProfileService(new CaseDeadlineService))->report($this->cases([
            [1, 0, 10],
            [2, 1, 11],
            [3, 1, 14],
            [4, 2, 20],
        ]));

        $this->assertEquals([2.5, 1.0, 12.5], $report['cohort_stats']['medians']);
        $this->assertSame([[1, 4], [0, 2], [10, 20]], $report['cohort_stats']['ranges']);
    }

    public function test_investigator_breakdown_counts_profiles_and_orders_deterministically(): void
    {
        $cases = $this->cases([
            [1, 1, 5], [1, 1, 6], [1, 1, 7], [1, 1, 8], [1, 1, 9],
            [3, 2, 40], [3, 2, 42], [3, 2, 44], [3, 2, 46], [3, 2, 48],
            [5, 4, 130], [5, 4, 132], [5, 4, 135], [5, 4, 140], [5, 4, 145],
        ]);
        foreach ($cases as $index => $case) {
            // First 10 fast/mid cases -> Ana; last 5 slow (>120d) cases -> Ben (4) and Ana (1).
            $isBen = $index >= 11;
            $case->investigator_id = $isBen ? 2 : 1;
            $case->investigator = (object) ['full_name' => $isBen ? 'Ben Santos' : 'Ana Cruz'];
        }

        $service = new CaseProfileService(new CaseDeadlineService);
        $report = $service->report($cases);
        $this->assertSame($report, $service->report(array_reverse($cases)));
        $this->assertSame([
            ['id' => 2, 'name' => 'Ben Santos', 'total' => 4, 'counts' => [0, 0, 4], 'over_120_count' => 4],
            ['id' => 1, 'name' => 'Ana Cruz', 'total' => 11, 'counts' => [5, 5, 1], 'over_120_count' => 1],
        ], $report['investigator_breakdown']);

        // Swapping investigator assignments changes breakdown only, never cluster memberships or means.
        $swapped = array_map(static fn ($c) => clone $c, $cases);
        foreach ($swapped as $index => $case) {
            if ($index === 0) {
                $case->investigator_id = null;
                $case->investigator = null;
            } else {
                $case->investigator_id = $case->investigator_id === 1 ? 2 : 1;
                $case->investigator = (object) ['full_name' => $case->investigator_id === 2 ? 'Ben Santos' : 'Ana Cruz'];
            }
        }
        $swappedReport = $service->report($swapped);
        $this->assertSame(
            array_map(static fn ($p) => array_column($p['members'], 'id'), $report['profiles']),
            array_map(static fn ($p) => array_column($p['members'], 'id'), $swappedReport['profiles'])
        );
        $this->assertSame([
            ['id' => 1, 'name' => 'Ana Cruz', 'total' => 4, 'counts' => [0, 0, 4], 'over_120_count' => 4],
            ['id' => 2, 'name' => 'Ben Santos', 'total' => 10, 'counts' => [4, 5, 1], 'over_120_count' => 1],
            ['id' => null, 'name' => null, 'total' => 1, 'counts' => [1, 0, 0], 'over_120_count' => 0],
        ], $swappedReport['investigator_breakdown']);
    }

    public function test_seed_aware_selection_recovers_balanced_fit_when_outlier_exists(): void
    {
        // Constant complexity and party counts with one 200d outlier:
        // isolating 200d yields a lower SSE (~1.33) than the balanced fit (~3.18), so a balanced
        // >=3 fit is only chosen because seed selection prefers >=3-member fits over lower-SSE unbalanced ones.
        $vectors = [
            [3, 1, 5], [3, 1, 6], [3, 1, 7], [3, 1, 8], [3, 1, 9],
            [3, 1, 40], [3, 1, 42], [3, 1, 44], [3, 1, 46], [3, 1, 48],
            [3, 1, 90], [3, 1, 95], [3, 1, 100], [3, 1, 105], [3, 1, 200],
        ];
        $service = new CaseProfileService(new CaseDeadlineService);
        $report = $service->report($this->cases($vectors));

        $this->assertNull($report['reason']);
        $this->assertCount(3, $report['profiles']);
        foreach ($report['profiles'] as $profile) {
            $this->assertGreaterThanOrEqual(3, count($profile['members']));
        }
    }

    public function test_invalid_k_is_rejected_and_empty_sensitivity_degrades_safely(): void
    {
        $service = new CaseProfileService(new CaseDeadlineService);
        $empty = $service->sensitivity([]);
        $this->assertSame(0, $empty['eligible']);
        $this->assertSame(0, $empty['leave_longest_out']['omitted_count']);
        $this->assertSame([], $empty['complexity_groups']);

        $this->expectException(\InvalidArgumentException::class);
        $service->report([], 1);
    }

    public function test_complexity_groups_and_sensitivity_output_aggregates_without_pii(): void
    {
        $vectors = [];
        for ($i = 0; $i < 5; $i++) {
            $vectors[] = [1, 1, 5 + $i];
            $vectors[] = [2, 2, 25 + $i];
            $vectors[] = [4, 3, 60 + $i];
            $vectors[] = [5, 5, 130]; // 5 ties at max duration 130
        }
        $cases = $this->cases($vectors);
        $service = new CaseProfileService(new CaseDeadlineService);
        $report = $service->report($cases);
        $this->assertSame([1, 2, 4, 5], array_column($report['complexity_groups'], 'weight'));
        $this->assertEquals([1.0, 1.0, 7.0], $report['complexity_groups'][0]['means']);
        $this->assertEquals([1.0, 1.0, 7.0], $report['complexity_groups'][0]['stats']['medians']);
        $this->assertSame([9, 8, 7, 6, 5], array_map(
            static fn ($m) => $m['values'][2],
            $report['complexity_groups'][0]['members']
        ));
        $this->assertSame(5, $report['complexity_groups'][3]['stats']['over_120_count']);

        $sensitivity = $service->sensitivity($cases);

        $this->assertSame(20, $sensitivity['eligible']);
        $this->assertSame([1, 2, 4, 5], array_column($sensitivity['complexity_groups'], 'weight'));
        foreach ([2, 3, 4] as $k) {
            $this->assertNull($sensitivity['fits'][$k]['reason']);
            $this->assertCount($k, $sensitivity['fits'][$k]['groups']);
        }
        $this->assertNotNull($sensitivity['fits'][2]['movement_from_k3']);
        $this->assertNotNull($sensitivity['fits'][4]['movement_from_k3']);
        foreach ([2, 4] as $k) {
            foreach ($sensitivity['fits'][$k]['movement_from_k3'] as $idx => $row) {
                $this->assertSame($sensitivity['fits'][3]['groups'][$idx]['count'], array_sum($row));
            }
        }

        // Leave-longest-out omits all 5 ties at 130 days, leaving 15 cases that still fit k=3.
        $this->assertSame(5, $sensitivity['leave_longest_out']['omitted_count']);
        $this->assertSame(130, $sensitivity['leave_longest_out']['omitted_days']);
        $this->assertSame(15, $sensitivity['leave_longest_out']['eligible_remaining']);
        $this->assertCount(3, $sensitivity['leave_longest_out']['groups']);
        $this->assertSame(15, array_sum(array_map('array_sum', $sensitivity['leave_longest_out']['movement_from_k3'])));

        $json = json_encode($sensitivity, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('TEST-', $json);
    }

    public function test_fir_time_snapshot_overrides_drifted_current_values_and_reports_provenance(): void
    {
        $snapTimeline = (new CaseTimeline)->forceFill([
            'date_of_docket' => '2026-01-01',
            'date_fir_submitted' => '2026-01-11',
            'fir_snapshot_complexity' => 2,
            'fir_snapshot_victims_count' => 1,
            'fir_snapshot_respondents_count' => 2,
            'fir_snapshot_complainants_count' => 0,
        ]);
        $snapshotted = (object) [
            'id' => 1,
            'docket_no' => 'SNAP-1',
            'complexity_weight' => 5, // drifted after FIR
            'complexity_defaulted_on_import' => false,
            'victims_count' => 9,
            'respondents_count' => 9,
            'complainants_count' => 9,
            'timeline' => $snapTimeline,
        ];
        // Partial snapshot (missing complainants_count) falls back to current counts.
        $partialTimeline = (new CaseTimeline)->forceFill([
            'date_of_docket' => '2026-01-01',
            'date_fir_submitted' => '2026-01-21',
            'fir_snapshot_complexity' => 4,
            'fir_snapshot_victims_count' => 5,
            'fir_snapshot_respondents_count' => 5,
            'fir_snapshot_complainants_count' => null,
        ]);
        $legacyDefaulted = (object) [
            'id' => 2,
            'docket_no' => 'LEG-1',
            'complexity_weight' => 3,
            'complexity_defaulted_on_import' => true,
            'victims_count' => 1,
            'respondents_count' => 1,
            'complainants_count' => 0,
            'timeline' => $partialTimeline,
        ];
        // Invalid snapshot complexity (0) excludes the case without incrementing provenance counts.
        $invalidSnapTimeline = (new CaseTimeline)->forceFill([
            'date_of_docket' => '2026-01-01',
            'date_fir_submitted' => '2026-01-25',
            'fir_snapshot_complexity' => 0,
            'fir_snapshot_victims_count' => 1,
            'fir_snapshot_respondents_count' => 1,
            'fir_snapshot_complainants_count' => 0,
        ]);
        $invalidSnap = (object) [
            'id' => 3,
            'docket_no' => 'BAD-SNAP',
            'complexity_weight' => 3,
            'complexity_defaulted_on_import' => true,
            'victims_count' => 1,
            'respondents_count' => 1,
            'complainants_count' => 0,
            'timeline' => $invalidSnapTimeline,
        ];

        $report = (new CaseProfileService(new CaseDeadlineService))->report([$snapshotted, $legacyDefaulted, $invalidSnap]);

        $this->assertSame(1, $report['excluded']['Invalid complexity']);
        $this->assertSame([
            'snapshot_count' => 1,
            'current_fallback_count' => 1,
            'import_default_count' => 1,
        ], $report['provenance']);

        $byId = [];
        foreach ($report['eligible_cases'] as $row) {
            $byId[$row['id']] = $row;
        }
        $this->assertSame([2, 3, 10], $byId[1]['values']);
        $this->assertTrue($byId[1]['snapshot_used']);
        $this->assertSame([3, 2, 20], $byId[2]['values']);
        $this->assertFalse($byId[2]['snapshot_used']);
        $this->assertTrue($byId[2]['complexity_defaulted_on_import']);
    }

    public function test_symmetric_equidistant_observations_are_reproducible(): void
    {
        $points = [];
        foreach ([1, 2, 3, 4, 5] as $weight) {
            array_push($points, ...array_fill(0, 4, [$weight, 1, 1]));
        }
        $cases = $this->cases($points);
        $service = new CaseProfileService(new CaseDeadlineService);
        $report = $service->report($cases);
        $this->assertCount(3, $report['profiles']);
        $this->assertSame($report, $service->report(array_reverse($cases)));
    }
}

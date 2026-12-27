<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Random\Engine\Mt19937;
use Random\Randomizer;

class CaseProfileService
{
    private const AXIS_LABELS = [
        0 => 'Complexity (1–5)',
        1 => 'Party records',
        2 => 'Days to FIR',
    ];

    public function __construct(private readonly CaseDeadlineService $deadlines) {}

    /** The caller supplies visible cases with an in-period FIR, timeline and all three party counts. */
    public function report(iterable $cases, int $k = 3): array
    {
        if ($k < 2) {
            throw new \InvalidArgumentException('Profile count k must be at least 2.');
        }

        $rows = [];
        $excluded = ['Missing docket date' => 0, 'FIR precedes docket' => 0, 'Invalid complexity' => 0];
        $excludedCases = [];
        $snapshotCount = 0;
        $currentFallbackCount = 0;
        $importDefaultCount = 0;

        foreach ($cases as $case) {
            if ($case->timeline?->date_fir_submitted === null) {
                continue;
            }

            $timeline = $case->timeline;
            $hasSnapshot = ($timeline->fir_snapshot_complexity ?? null) !== null
                && ($timeline->fir_snapshot_victims_count ?? null) !== null
                && ($timeline->fir_snapshot_respondents_count ?? null) !== null
                && ($timeline->fir_snapshot_complainants_count ?? null) !== null;
            $effectiveComplexity = $hasSnapshot
                ? (int) $timeline->fir_snapshot_complexity
                : (int) $case->complexity_weight;

            $days = $this->deadlines->daysToFir($timeline);
            $reason = null;
            if ($days === null) {
                $reason = 'Missing docket date';
            } elseif ($days < 0) {
                $reason = 'FIR precedes docket';
            } elseif ($effectiveComplexity < 1 || $effectiveComplexity > 5) {
                $reason = 'Invalid complexity';
            }

            if ($reason !== null) {
                $excluded[$reason]++;
                $excludedCases[$case->id] = [
                    'id' => $case->id,
                    'docket' => $case->docket_no,
                    'title' => $case->case_title ?? null,
                    'reason' => $reason,
                ];

                continue;
            }

            $victims = $hasSnapshot ? (int) $timeline->fir_snapshot_victims_count : (int) $case->victims_count;
            $respondents = $hasSnapshot ? (int) $timeline->fir_snapshot_respondents_count : (int) $case->respondents_count;
            $complainants = $hasSnapshot ? (int) $timeline->fir_snapshot_complainants_count : (int) $case->complainants_count;
            $importDefault = (bool) ($case->complexity_defaulted_on_import ?? false);

            if ($hasSnapshot) {
                $snapshotCount++;
            } else {
                $currentFallbackCount++;
            }
            if ($importDefault) {
                $importDefaultCount++;
            }

            $hasInvestigator = ! ($case instanceof Model) || $case->relationLoaded('investigator');
            $investigatorName = $hasInvestigator ? (($case->investigator->full_name ?? null) ?: null) : null;
            $rows[$case->id] = [
                'id' => $case->id,
                'docket' => $case->docket_no,
                'title' => $case->case_title ?? null,
                'status' => $case->status ?? null,
                'investigator_id' => $hasInvestigator ? ($case->investigator_id ?? null) : null,
                'investigator' => $investigatorName,
                'is_torture' => $case->is_torture_case ?? null,
                'docket_date' => $timeline->date_of_docket?->format('Y-m-d'),
                'fir_date' => $timeline->date_fir_submitted?->format('Y-m-d'),
                'snapshot_used' => $hasSnapshot,
                'complexity_defaulted_on_import' => $importDefault,
                'parties' => [
                    'victims' => $victims,
                    'respondents' => $respondents,
                    'complainants' => $complainants,
                ],
                'values' => [$effectiveComplexity, $victims + $respondents + $complainants, $days],
            ];
        }

        // Numeric case-ID order keeps K-means++ seeding deterministic and input-order invariant.
        ksort($rows, SORT_NUMERIC);
        $rows = array_values($rows);
        $points = array_column($rows, 'values');
        $n = count($rows);
        $cohortStats = $n ? $this->summary($points) : null;
        $means = $cohortStats['means'] ?? null;

        $excludedList = array_values($excludedCases);
        usort($excludedList, static fn ($a, $b) => [$a['docket'], $a['id']] <=> [$b['docket'], $b['id']]);

        $constantAxes = [];
        if ($n >= 2) {
            foreach (self::AXIS_LABELS as $axis => $label) {
                [$min, $max] = $cohortStats['ranges'][$axis];
                if ($min === $max) {
                    $constantAxes[] = ['axis' => $axis, 'label' => $label, 'value' => $min];
                }
            }
        }

        $report = [
            'k' => $k,
            'submitted' => $n + array_sum($excluded),
            'eligible' => $n,
            'excluded' => $excluded,
            'excluded_cases' => $excludedList,
            'provenance' => [
                'snapshot_count' => $snapshotCount,
                'current_fallback_count' => $currentFallbackCount,
                'import_default_count' => $importDefaultCount,
            ],
            'cohort' => $means,
            'cohort_stats' => $cohortStats,
            'constant_axes' => $constantAxes,
            'eligible_cases' => $this->sortMembersForDisplay($rows),
            'complexity_groups' => $this->complexityGroups($rows),
            'profiles' => [],
            'outlier_cases' => [],
            'investigator_breakdown' => [],
            'reason' => null,
        ];

        $minEligible = max(15, 3 * $k);
        if ($n < $minEligible) {
            $report['reason'] = $minEligible === 15
                ? 'At least 15 eligible cases are needed. Try a longer FIR submission period.'
                : "At least {$minEligible} eligible cases are needed for {$k} profiles.";

            return $report;
        }
        if (count(array_unique($points, SORT_REGULAR)) < $k) {
            $report['reason'] = $k === 3
                ? 'Fewer than three distinct combinations of recorded values are available.'
                : "Fewer than {$k} distinct combinations of recorded values are available.";

            return $report;
        }

        foreach ($means as $axis => $mean) {
            $variance = 0.0;
            foreach ($points as $point) {
                $variance += ($point[$axis] - $mean) ** 2;
            }
            $scale = sqrt($variance / $n);
            foreach ($points as $i => $point) {
                $points[$i][$axis] = $scale > 0 ? ($point[$axis] - $mean) / $scale : 0.0;
            }
        }

        $bestBalanced = null;
        $bestAny = null;
        for ($seed = 1; $seed <= 10; $seed++) {
            $fit = $this->fit($points, $seed, $k);
            if ($fit === null) {
                continue;
            }
            if ($bestAny === null || $fit['error'] < $bestAny['error']) {
                $bestAny = $fit;
            }
            if (min($fit['sizes']) >= 3 && ($bestBalanced === null || $fit['error'] < $bestBalanced['error'])) {
                $bestBalanced = $fit;
            }
        }

        if ($bestAny === null) {
            $report['reason'] = $k === 3
                ? 'Three stable profiles could not be fitted for this period.'
                : "{$k} stable profiles could not be fitted for this period.";

            return $report;
        }

        if ($bestBalanced === null) {
            $groups = [];
            foreach ($bestAny['labels'] as $i => $label) {
                $groups[$label][] = $rows[$i];
            }
            $outliers = [];
            foreach ($groups as $members) {
                if (count($members) < 3) {
                    array_push($outliers, ...$members);
                }
            }
            $report['outlier_cases'] = $this->sortMembersForDisplay($outliers);
            $report['reason'] = 'Extreme or isolated values caused every fit to include a profile with fewer than three cases. Try a longer period or review the By complexity (1–5) view.';

            return $report;
        }

        $groups = [];
        foreach ($bestBalanced['labels'] as $i => $label) {
            $groups[$label][] = $rows[$i];
        }
        foreach ($groups as $members) {
            $stats = $this->summary(array_column($members, 'values'));
            $report['profiles'][] = [
                'means' => $stats['means'],
                'stats' => $stats,
                'members' => $this->sortMembersForDisplay($members),
            ];
        }
        $order = static fn ($group) => [
            $group['means'][2],
            $group['means'][1],
            $group['means'][0],
            min(array_column($group['members'], 'id')),
        ];
        usort($report['profiles'], static fn ($a, $b) => $order($a) <=> $order($b));
        $report['investigator_breakdown'] = $this->investigatorBreakdown($report['profiles']);

        return $report;
    }

    /**
     * Aggregate-only sensitivity analysis for CASE_PROFILES_PILOT.md (k = 2, 3, 4 and leave-longest-out).
     * Never returns case PII, docket numbers, titles, or names.
     *
     * @return array<string, mixed>
     */
    public function sensitivity(iterable $cases): array
    {
        $collection = is_array($cases) ? $cases : iterator_to_array($cases, false);
        $base = $this->report($collection, 3);
        $fits = [];
        foreach ([2, 3, 4] as $k) {
            $fit = $k === 3 ? $base : $this->report($collection, $k);
            $fits[$k] = [
                'k' => $k,
                'reason' => $fit['reason'],
                'groups' => array_map(static fn ($profile, $idx) => [
                    'profile' => $idx + 1,
                    'count' => count($profile['members']),
                    'means' => $profile['means'],
                    'medians' => $profile['stats']['medians'],
                    'ranges' => $profile['stats']['ranges'],
                    'over_120_count' => $profile['stats']['over_120_count'],
                ], $fit['profiles'], array_keys($fit['profiles'])),
                'movement_from_k3' => $k === 3 ? null : $this->movementMatrix($base['profiles'], $fit['profiles']),
            ];
        }

        // Leave-longest-out omits every eligible case tied at the maximum duration.
        $leaveLongestOut = ['omitted_count' => 0, 'omitted_days' => null, 'eligible_remaining' => $base['eligible'], 'reason' => null, 'groups' => [], 'movement_from_k3' => null];
        if ($base['eligible'] > 0) {
            $maxDays = $base['cohort_stats']['ranges'][2][1];
            $omittedIds = [];
            foreach ($base['eligible_cases'] as $row) {
                if ($row['values'][2] === $maxDays) {
                    $omittedIds[$row['id']] = true;
                }
            }
            $filtered = array_values(array_filter($collection, static fn ($case) => ! isset($omittedIds[$case->id])));
            $refit = $this->report($filtered, 3);
            $leaveLongestOut = [
                'omitted_count' => count($omittedIds),
                'omitted_days' => $maxDays,
                'eligible_remaining' => $refit['eligible'],
                'reason' => $refit['reason'],
                'groups' => array_map(static fn ($profile, $idx) => [
                    'profile' => $idx + 1,
                    'count' => count($profile['members']),
                    'means' => $profile['means'],
                    'medians' => $profile['stats']['medians'],
                    'ranges' => $profile['stats']['ranges'],
                    'over_120_count' => $profile['stats']['over_120_count'],
                ], $refit['profiles'], array_keys($refit['profiles'])),
                'movement_from_k3' => $this->movementMatrix($base['profiles'], $refit['profiles']),
            ];
        }

        return [
            'submitted' => $base['submitted'],
            'eligible' => $base['eligible'],
            'excluded' => $base['excluded'],
            'provenance' => $base['provenance'],
            'constant_axes' => $base['constant_axes'],
            'cohort_stats' => $base['cohort_stats'],
            'fits' => $fits,
            'leave_longest_out' => $leaveLongestOut,
            'complexity_groups' => array_map(static fn ($group) => [
                'weight' => $group['weight'],
                'count' => count($group['members']),
                'means' => $group['means'],
                'medians' => $group['stats']['medians'],
                'ranges' => $group['stats']['ranges'],
                'over_120_count' => $group['stats']['over_120_count'],
            ], $base['complexity_groups']),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{weight: int, means: list<float>, stats: array<string, mixed>, members: list<array<string, mixed>>}>
     */
    private function complexityGroups(array $rows): array
    {
        $byWeight = [];
        foreach ($rows as $row) {
            $byWeight[$row['values'][0]][] = $row;
        }
        ksort($byWeight, SORT_NUMERIC);

        $groups = [];
        foreach ($byWeight as $weight => $members) {
            $stats = $this->summary(array_column($members, 'values'));
            $groups[] = [
                'weight' => (int) $weight,
                'means' => $stats['means'],
                'stats' => $stats,
                'members' => $this->sortMembersForDisplay($members),
            ];
        }

        return $groups;
    }

    /**
     * Cross-tabulate how cases in $fromProfiles land across $toProfiles by numeric case ID.
     *
     * @param  list<array<string, mixed>>  $fromProfiles
     * @param  list<array<string, mixed>>  $toProfiles
     * @return list<list<int>>|null
     */
    private function movementMatrix(array $fromProfiles, array $toProfiles): ?array
    {
        if ($fromProfiles === [] || $toProfiles === []) {
            return null;
        }

        $targetIndexById = [];
        foreach ($toProfiles as $col => $profile) {
            foreach ($profile['members'] as $member) {
                $targetIndexById[$member['id']] = $col;
            }
        }

        $colCount = count($toProfiles);
        $matrix = [];
        foreach ($fromProfiles as $profile) {
            $row = array_fill(0, $colCount, 0);
            foreach ($profile['members'] as $member) {
                if (isset($targetIndexById[$member['id']])) {
                    $row[$targetIndexById[$member['id']]]++;
                }
            }
            $matrix[] = $row;
        }

        return $matrix;
    }

    /**
     * Descriptive count of how each investigator's cases landed across the fitted profiles.
     * Investigator identity is never an input to K-means.
     *
     * @param  list<array<string, mixed>>  $profiles
     * @return list<array{id: ?int, name: ?string, total: int, counts: list<int>, over_120_count: int}>
     */
    private function investigatorBreakdown(array $profiles): array
    {
        $hasAttribution = false;
        foreach ($profiles as $profile) {
            foreach ($profile['members'] as $member) {
                if ($member['investigator'] !== null || $member['investigator_id'] !== null) {
                    $hasAttribution = true;
                    break 2;
                }
            }
        }
        if (! $hasAttribution) {
            return [];
        }

        $profileCount = count($profiles);
        $lastProfileIndex = $profileCount - 1;
        $byInvestigator = [];
        foreach ($profiles as $profileIndex => $profile) {
            foreach ($profile['members'] as $member) {
                $id = $member['investigator_id'];
                $key = $id !== null ? 'id:'.$id : 'unassigned';
                $byInvestigator[$key] ??= [
                    'id' => $id,
                    'name' => $member['investigator'],
                    'total' => 0,
                    'counts' => array_fill(0, $profileCount, 0),
                    'over_120_count' => 0,
                ];
                $byInvestigator[$key]['total']++;
                $byInvestigator[$key]['counts'][$profileIndex]++;
                if ($member['values'][2] > CaseDeadlineService::HUNDRED_TWENTIETH_DAY) {
                    $byInvestigator[$key]['over_120_count']++;
                }
            }
        }

        $rows = array_values($byInvestigator);
        usort($rows, static fn ($a, $b) => [
            -$a['counts'][$lastProfileIndex],
            -$a['over_120_count'],
            -$a['total'],
            $a['name'] === null ? 1 : 0,
            $a['name'] ?? '',
            $a['id'] ?? PHP_INT_MAX,
        ] <=> [
            -$b['counts'][$lastProfileIndex],
            -$b['over_120_count'],
            -$b['total'],
            $b['name'] === null ? 1 : 0,
            $b['name'] ?? '',
            $b['id'] ?? PHP_INT_MAX,
        ]);

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $members
     * @return list<array<string, mixed>>
     */
    private function sortMembersForDisplay(array $members): array
    {
        usort($members, static fn ($a, $b) => [
            -$a['values'][2],
            $a['docket'],
            $a['id'],
        ] <=> [
            -$b['values'][2],
            $b['docket'],
            $b['id'],
        ]);

        return $members;
    }

    /**
     * @param  list<array{0: int|float, 1: int|float, 2: int|float}>  $points
     * @return array{means: list<float>, medians: list<float>, ranges: list<array{0: int|float, 1: int|float}>, over_120_count: int, over_120_share: float}
     */
    private function summary(array $points): array
    {
        $count = count($points);
        $means = $this->means($points);
        $medians = [];
        $ranges = [];

        for ($axis = 0; $axis < 3; $axis++) {
            $values = array_column($points, $axis);
            sort($values, SORT_NUMERIC);
            $mid = intdiv($count, 2);
            $medians[] = $count % 2 === 1
                ? (float) $values[$mid]
                : ($values[$mid - 1] + $values[$mid]) / 2.0;
            $ranges[] = [$values[0], $values[$count - 1]];
        }

        $over120 = count(array_filter(
            array_column($points, 2),
            static fn ($days) => $days > CaseDeadlineService::HUNDRED_TWENTIETH_DAY
        ));

        return [
            'means' => $means,
            'medians' => $medians,
            'ranges' => $ranges,
            'over_120_count' => $over120,
            'over_120_share' => 100.0 * $over120 / $count,
        ];
    }

    private function means(array $points): array
    {
        $means = [];
        for ($axis = 0; $axis < 3; $axis++) {
            $means[] = array_sum(array_column($points, $axis)) / count($points);
        }

        return $means;
    }

    private function distance(array $a, array $b): float
    {
        return ($a[0] - $b[0]) ** 2 + ($a[1] - $b[1]) ** 2 + ($a[2] - $b[2]) ** 2;
    }

    private function fit(array $points, int $seed, int $k = 3): ?array
    {
        $random = new Randomizer(new Mt19937($seed));
        $centers = [$points[$random->getInt(0, count($points) - 1)]];
        // K-means++ samples each next center in proportion to squared distance to the nearest center.
        while (count($centers) < $k) {
            $weights = [];
            foreach ($points as $point) {
                $weights[] = min(array_map(fn ($center) => $this->distance($point, $center), $centers));
            }
            $threshold = $random->nextFloat() * array_sum($weights);
            $cumulative = 0.0;
            foreach ($weights as $i => $weight) {
                $cumulative += $weight;
                if ($cumulative > $threshold) {
                    $centers[] = $points[$i];
                    break;
                }
            }
            if ($cumulative <= $threshold) {
                return null;
            }
        }

        $previous = [];
        for ($iteration = 0; $iteration < 100; $iteration++) {
            $groups = $labels = [];
            $error = 0.0;
            foreach ($points as $point) {
                $distances = array_map(fn ($center) => $this->distance($point, $center), $centers);
                $nearest = min($distances);
                $label = array_search($nearest, $distances, true);
                $labels[] = $label;
                $groups[$label][] = $point;
                $error += $nearest;
            }
            if (count($groups) !== $k) {
                return null;
            }
            if ($labels === $previous) {
                return ['labels' => $labels, 'error' => $error, 'sizes' => array_map('count', $groups)];
            }
            $previous = $labels;
            foreach ($groups as $label => $members) {
                $centers[$label] = $this->means($members);
            }
        }

        return null;
    }
}

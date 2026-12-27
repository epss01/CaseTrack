<?php

namespace App\Console\Commands;

use App\Models\CaseModel;
use App\Models\Role;
use App\Services\CaseDeadlineService;
use App\Services\CaseProfileService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CaseProfileSensitivityCommand extends Command
{
    protected $signature = 'cases:profile-sensitivity
        {--from= : Inclusive FIR start date (YYYY-MM-DD, defaults to start of current year)}
        {--to= : Inclusive FIR end date (YYYY-MM-DD, defaults to today)}
        {--investigator= : Optional Investigator user ID to scope the cohort}
        {--exclude-import-defaults : Exclude cases carrying an unedited import-default complexity of 3}
        {--json : Output machine-readable aggregate JSON without PII}';

    protected $description = 'Read-only sensitivity check (k = 2, 3, 4, leave-longest-out, and complexity 1–5) for Case profiles';

    public function handle(CaseProfileService $profiles): int
    {
        $today = CarbonImmutable::today();
        $fromOption = $this->option('from');
        $toOption = $this->option('to');
        $from = $fromOption === null || $fromOption === '' ? $today->startOfYear()->toDateString() : $fromOption;
        $to = $toOption === null || $toOption === '' ? $today->toDateString() : $toOption;
        $investigatorOption = $this->option('investigator');
        $investigatorId = $investigatorOption === null || $investigatorOption === '' ? null : $investigatorOption;

        $validator = Validator::make([
            'from' => $from,
            'to' => $to,
            'investigator' => $investigatorId,
        ], [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'investigator' => ['bail', 'nullable', 'integer', Role::investigatorRule()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::INVALID;
        }

        $excludeImportDefaults = (bool) $this->option('exclude-import-defaults');

        $cases = DB::transaction(fn () => CaseModel::query()
            ->when($investigatorId !== null, fn ($query) => $query->where('investigator_id', (int) $investigatorId))
            ->when($excludeImportDefaults, fn ($query) => $query->where('complexity_defaulted_on_import', false))
            ->whereHas('timeline', fn ($timeline) => $timeline
                ->where('date_fir_submitted', '>=', CaseDeadlineService::inclusiveStartDate($from))
                ->where('date_fir_submitted', '<', CaseDeadlineService::exclusiveEndDate($to)))
            ->select(['id', 'docket_no', 'complexity_weight', 'complexity_defaulted_on_import'])
            ->with('timeline:case_id,date_of_docket,date_fir_submitted,fir_snapshot_complexity,fir_snapshot_victims_count,fir_snapshot_respondents_count,fir_snapshot_complainants_count')
            ->withCount(['victims', 'respondents', 'complainants'])
            ->get());

        $analysis = $profiles->sensitivity($cases);
        $payload = [
            'period' => ['from' => $from, 'to' => $to],
            'scope' => $investigatorId !== null ? 'investigator' : 'office_wide',
            'excluded_import_defaults' => $excludeImportDefaults,
        ] + $analysis;

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        }

        $this->info("Case profiles sensitivity ({$from} to {$to}) — read-only, aggregate only (no PII)");
        $this->line("Submitted: {$analysis['submitted']} | Eligible: {$analysis['eligible']} | Snapshots: {$analysis['provenance']['snapshot_count']} | Current-record fallbacks: {$analysis['provenance']['current_fallback_count']} | Import-default 3: {$analysis['provenance']['import_default_count']}");
        if ($excludeImportDefaults) {
            $this->line('Filter active: excluded cases carrying an unedited import-default complexity of 3.');
        }
        if ($analysis['constant_axes'] !== []) {
            $axes = implode(', ', array_map(
                static fn ($a) => "{$a['label']}={$a['value']}",
                $analysis['constant_axes']
            ));
            $this->warn("Constant measurements: {$axes}");
        }

        foreach ([2, 3, 4] as $k) {
            $fit = $analysis['fits'][$k];
            $this->newLine();
            $this->line("=== Fit k = {$k} ===");
            if ($fit['reason'] !== null) {
                $this->warn($fit['reason']);

                continue;
            }
            $this->renderGroupsTable($fit['groups'], 'Profile');
            if ($fit['movement_from_k3'] !== null) {
                $this->renderMovementTable($fit['movement_from_k3'], "k=3 -> k={$k} movement");
            }
        }

        $llo = $analysis['leave_longest_out'];
        $this->newLine();
        $this->line('=== Leave-longest-out (k = 3) ===');
        if ($llo['omitted_count'] === 0) {
            $this->line('No eligible cases to omit.');
        } else {
            $this->line("Omitted {$llo['omitted_count']} case(s) tied at {$llo['omitted_days']} days ({$llo['eligible_remaining']} remaining).");
            if ($llo['reason'] !== null) {
                $this->warn($llo['reason']);
            } else {
                $this->renderGroupsTable($llo['groups'], 'Profile');
                if ($llo['movement_from_k3'] !== null) {
                    $this->renderMovementTable($llo['movement_from_k3'], 'Full k=3 -> Leave-longest-out k=3 movement');
                }
            }
        }

        $this->newLine();
        $this->line('=== By complexity (1–5) ===');
        if ($analysis['complexity_groups'] === []) {
            $this->line('No eligible cases.');
        } else {
            $this->table(
                ['Complexity', 'Cases', 'Mean parties', 'Mean days', 'Median days', 'Range days', '>120d'],
                array_map(static fn ($g) => [
                    $g['weight'],
                    $g['count'],
                    number_format($g['means'][1], 1),
                    number_format($g['means'][2], 1),
                    number_format($g['medians'][2], 1),
                    "{$g['ranges'][2][0]}–{$g['ranges'][2][1]}",
                    $g['over_120_count'],
                ], $analysis['complexity_groups'])
            );
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $groups
     */
    private function renderGroupsTable(array $groups, string $label): void
    {
        $this->table(
            [$label, 'Cases', 'Mean comp', 'Mean parties', 'Mean days', 'Median days', 'Range days', '>120d'],
            array_map(static fn ($g) => [
                "{$label} {$g['profile']}",
                $g['count'],
                number_format($g['means'][0], 1),
                number_format($g['means'][1], 1),
                number_format($g['means'][2], 1),
                number_format($g['medians'][2], 1),
                "{$g['ranges'][2][0]}–{$g['ranges'][2][1]}",
                $g['over_120_count'],
            ], $groups)
        );
    }

    /**
     * @param  list<list<int>>  $matrix
     */
    private function renderMovementTable(array $matrix, string $title): void
    {
        $cols = count($matrix[0]);
        $headers = [$title, ...array_map(static fn ($i) => 'Group '.($i + 1), range(0, $cols - 1))];
        $rows = [];
        foreach ($matrix as $rowIdx => $counts) {
            $rows[] = ['k=3 Profile '.($rowIdx + 1), ...$counts];
        }
        $this->table($headers, $rows);
    }
}

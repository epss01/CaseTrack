<?php

namespace App\Services;

use App\Models\CaseTimeline;
use Carbon\CarbonImmutable;
use DateTimeInterface;

class CaseDeadlineService
{
    public const WARNING_WINDOW_DAYS = 14;

    public const EXTENSION_DAYS = 30;

    public const SIXTIETH_DAY = 60;

    public const HUNDRED_TWENTIETH_DAY = 120;

    public const FIR_TARGET_DAYS = 100;

    /** Prototype assumption: an external +30-day grant ends 90 calendar days after docketing. */
    public const EXTENDED_TORTURE_DAYS = 90;

    public const SIXTY_DAY_ENABLED = true;

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_OVERDUE = 'overdue';

    public const STATUS_DUE_SOON = 'due_soon';

    public const STATUS_ON_TRACK = 'on_track';

    private const MILESTONES = [
        self::EXTENSION_DAYS => [
            'column' => 'extension_30_days',
            'discharged_by' => 'date_submission_rop',
            'label' => '30-day (ROP)',
        ],
        self::SIXTIETH_DAY => [
            'column' => 'submission_60th_day',
            'discharged_by' => 'date_submission_60th_day_rorp',
            'label' => '60th day (RORP)',
        ],
        self::HUNDRED_TWENTIETH_DAY => [
            'column' => 'submission_120th_day',
            'discharged_by' => 'date_fir_submitted',
            'label' => '120th day (ROP)',
        ],
    ];

    public static function deadlineOn(DateTimeInterface|string $docketedOn, int $days): CarbonImmutable
    {
        return CarbonImmutable::parse($docketedOn)->startOfDay()->addDays($days);
    }

    /**
     * @return array<string, CarbonImmutable>
     */
    public static function deadlinesFor(CarbonImmutable|string $docketedOn): array
    {
        $docketedOn = CarbonImmutable::parse($docketedOn)->startOfDay();

        return [
            'date_of_docket' => $docketedOn,
            'extension_30_days' => self::deadlineOn($docketedOn, self::EXTENSION_DAYS),
            'submission_60th_day' => self::deadlineOn($docketedOn, self::SIXTIETH_DAY),
            'submission_120th_day' => self::deadlineOn($docketedOn, self::HUNDRED_TWENTIETH_DAY),
            'target_date_fir' => self::deadlineOn($docketedOn, self::FIR_TARGET_DAYS),
        ];
    }

    /**
     * @return array{extension_30_days: string, submission_60th_day: ?string, submission_120th_day: string, target_date_fir: string}
     */
    public static function defaultMilestonesFor(CarbonImmutable|string $docketedOn, ?bool $isTortureCase): array
    {
        $deadlines = self::deadlinesFor($docketedOn);

        return [
            'extension_30_days' => $deadlines['extension_30_days']->toDateString(),
            'submission_60th_day' => $isTortureCase === true
                ? $deadlines['submission_60th_day']->toDateString()
                : null,
            'submission_120th_day' => $deadlines['submission_120th_day']->toDateString(),
            'target_date_fir' => $deadlines['target_date_fir']->toDateString(),
        ];
    }

    /**
     * Recalculate stored milestone dates that still match the previous docket-date defaults,
     * leaving explicit manual overrides and intentional clears intact.
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed>
     */
    public static function recalculateUnchangedDefaults(
        ?CaseTimeline $existing,
        CarbonImmutable|string $newDocketDate,
        ?bool $isTortureCase,
        array $submitted
    ): array {
        if ($existing?->date_of_docket === null) {
            return $submitted;
        }

        try {
            $oldDocketDate = CarbonImmutable::parse($existing->date_of_docket)->toDateString();
            $parsedNewDocket = CarbonImmutable::parse($newDocketDate)->toDateString();
        } catch (\Throwable) {
            return $submitted;
        }

        if ($oldDocketDate === $parsedNewDocket) {
            return $submitted;
        }

        $oldDefaults = self::defaultMilestonesFor($oldDocketDate, $isTortureCase);
        $newDefaults = self::defaultMilestonesFor($parsedNewDocket, $isTortureCase);

        foreach ($oldDefaults as $column => $oldDefault) {
            if ($oldDefault === null || ! array_key_exists($column, $submitted)) {
                continue;
            }

            $storedValue = $existing->{$column} !== null
                ? CarbonImmutable::parse($existing->{$column})->toDateString()
                : null;

            try {
                $submittedValue = filled($submitted[$column])
                    ? CarbonImmutable::parse((string) $submitted[$column])->toDateString()
                    : null;
            } catch (\Throwable) {
                continue;
            }

            if ($storedValue === $oldDefault && $submittedValue === $oldDefault) {
                $submitted[$column] = $newDefaults[$column];
            }
        }

        return $submitted;
    }

    public static function syncTortureSixtiethDayDefault(CaseTimeline $timeline, ?bool $isTortureCase): bool
    {
        if ($timeline->date_of_docket === null) {
            return false;
        }

        $defaultDate = self::deadlineOn($timeline->date_of_docket->toDateString(), self::SIXTIETH_DAY)->toDateString();
        $currentDate = $timeline->submission_60th_day?->toDateString();

        if ($isTortureCase === true && $currentDate === null) {
            $timeline->setAttribute('submission_60th_day', $defaultDate);

            return true;
        }

        if ($isTortureCase !== true && $currentDate === $defaultDate) {
            $timeline->setAttribute('submission_60th_day', null);

            return true;
        }

        return false;
    }

    /**
     * @return array<int, array{column: string, discharged_by: string|null, label: string}>
     */
    public static function visibleMilestones(): array
    {
        return array_filter(
            self::MILESTONES,
            fn (int $days) => $days !== self::SIXTIETH_DAY || self::SIXTY_DAY_ENABLED,
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * @return array<int, array{days: int, label: string, deadline: CarbonImmutable, status: string, days_remaining: int}>
     */
    public function statusesFor(?CaseTimeline $timeline, ?CarbonImmutable $today = null): array
    {
        if ($timeline?->date_of_docket === null) {
            return [];
        }

        $today = ($today ?? CarbonImmutable::today())->startOfDay();
        $docketedOn = CarbonImmutable::parse($timeline->date_of_docket)->startOfDay();

        $closedOut = $timeline->date_fir_submitted;

        $statuses = [];

        foreach (self::visibleMilestones() as $days => $milestone) {
            if ($days === self::SIXTIETH_DAY && ($timeline->case?->is_torture_case !== true)) {
                continue;
            }

            $deadline = $timeline->{$milestone['column']} !== null
                ? CarbonImmutable::parse($timeline->{$milestone['column']})->startOfDay()
                : self::deadlineOn($docketedOn, $days);

            if ($days === self::SIXTIETH_DAY && $timeline->extension_60th_days !== null) {
                // Preserve recorded legacy dates; the read-only preflight reports conflicts.
                $deadline = CarbonImmutable::parse($timeline->extension_60th_days)->startOfDay();
                $milestone['label'] = 'RORP deadline (external extension recorded)';
            }

            $dischargedOn = $closedOut ?? ($milestone['discharged_by'] === null
                ? null
                : $timeline->{$milestone['discharged_by']});

            $statuses[$days] = [
                'days' => $days,
                'label' => $milestone['label'],
                'deadline' => $deadline,
                'status' => $this->statusOf($deadline, $dischargedOn !== null, $today),
                'days_remaining' => (int) $today->diffInDays($deadline, false),
            ];
        }

        return $statuses;
    }

    /**
     * @return array{days: int, label: string, deadline: CarbonImmutable, status: string, days_remaining: int}|null
     */
    public function nextOutstandingFor(?CaseTimeline $timeline, ?CarbonImmutable $today = null): ?array
    {
        return collect($this->statusesFor($timeline, $today))
            ->reject(fn (array $milestone) => $milestone['status'] === self::STATUS_SUBMITTED)
            ->sortBy('days_remaining')
            ->first();
    }

    public function caseStatusFor(?CaseTimeline $timeline, ?CarbonImmutable $today = null): ?string
    {
        $statuses = $this->statusesFor($timeline, $today);

        if ($statuses === []) {
            return null;
        }

        $reported = array_column($statuses, 'status');

        foreach ([self::STATUS_OVERDUE, self::STATUS_DUE_SOON, self::STATUS_ON_TRACK] as $status) {
            if (in_array($status, $reported, true)) {
                return $status;
            }
        }

        return self::STATUS_SUBMITTED;
    }

    public function resolvedOn(?CaseTimeline $timeline): ?CarbonImmutable
    {
        return $timeline?->date_fir_submitted === null
            ? null
            : CarbonImmutable::parse($timeline->date_fir_submitted)->startOfDay();
    }

    public function daysToFir(?CaseTimeline $timeline): ?int
    {
        $fir = $this->resolvedOn($timeline);
        if ($fir === null || $timeline->date_of_docket === null) {
            return null;
        }

        return (int) CarbonImmutable::parse($timeline->date_of_docket)->startOfDay()->diffInDays($fir, false);
    }

    public function isIncomingIn(?CaseTimeline $timeline, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        if ($timeline?->date_of_docket === null) {
            return false;
        }

        return CarbonImmutable::parse($timeline->date_of_docket)->startOfDay()
            ->betweenIncluded($from->startOfDay(), $to->startOfDay());
    }

    public function isResolvedIn(?CaseTimeline $timeline, CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $this->resolvedOn($timeline)?->betweenIncluded($from->startOfDay(), $to->startOfDay()) ?? false;
    }

    public function isPendingAt(?CaseTimeline $timeline, CarbonImmutable $asOf): bool
    {
        if ($timeline?->date_of_docket === null) {
            return false;
        }

        $asOf = $asOf->startOfDay();

        if (CarbonImmutable::parse($timeline->date_of_docket)->startOfDay()->greaterThan($asOf)) {
            return false;
        }

        $resolved = $this->resolvedOn($timeline);

        return $resolved === null || $resolved->greaterThan($asOf);
    }

    public static function daysInPeriod(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return (int) $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
    }

    public static function inclusiveStartDate(DateTimeInterface|string $date): string
    {
        return CarbonImmutable::parse($date)->startOfDay()->toDateString();
    }

    /** Half-open upper bound (`< nextDay`) so indexed queries match both MariaDB DATE and SQLite datetime strings. */
    public static function exclusiveEndDate(DateTimeInterface|string $date): string
    {
        return CarbonImmutable::parse($date)->startOfDay()->addDay()->toDateString();
    }

    private function statusOf(CarbonImmutable $deadline, bool $discharged, CarbonImmutable $today): string
    {
        if ($discharged) {
            return self::STATUS_SUBMITTED;
        }

        if ($deadline->lessThan($today)) {
            return self::STATUS_OVERDUE;
        }

        if ($deadline->lessThanOrEqualTo($today->addDays(self::WARNING_WINDOW_DAYS))) {
            return self::STATUS_DUE_SOON;
        }

        return self::STATUS_ON_TRACK;
    }
}

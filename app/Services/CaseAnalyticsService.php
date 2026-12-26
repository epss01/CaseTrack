<?php

namespace App\Services;

use App\Models\CaseModel;
use Carbon\CarbonImmutable;

class CaseAnalyticsService
{
    public function __construct(private readonly CaseDeadlineService $deadlines) {}

    /**
     * $cases must be the full visible set with timeline loaded, not pre-filtered by the period.
     *
     * @param  iterable<CaseModel>  $cases
     * @return array{
     *     incoming: int, resolved: int, pending: int, period_days: int,
     *     clearance_rate: ?float, disposition_days: ?float,
     *     closed_without_date: int, untracked: int
     * }
     */
    public function clearanceAndDisposition(iterable $cases, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $incoming = $resolved = $pending = $closedWithoutDate = $untracked = 0;

        foreach ($cases as $case) {
            $timeline = $case->timeline;

            if ($timeline === null) {
                $untracked++;

                continue;
            }

            if ($this->deadlines->isIncomingIn($timeline, $from, $to)) {
                $incoming++;
            }

            if ($this->deadlines->isResolvedIn($timeline, $from, $to)) {
                $resolved++;
            }

            if ($this->deadlines->isPendingAt($timeline, $to)) {
                $pending++;
            }

            if ($case->status === CaseModel::STATUS_CLOSED && $this->deadlines->resolvedOn($timeline) === null) {
                $closedWithoutDate++;
            }
        }

        $periodDays = CaseDeadlineService::daysInPeriod($from, $to);

        return [
            'incoming' => $incoming,
            'resolved' => $resolved,
            'pending' => $pending,
            'period_days' => $periodDays,
            'clearance_rate' => $incoming > 0 ? round($resolved / $incoming * 100, 1) : null,
            'disposition_days' => $resolved > 0 ? round($pending / $resolved * $periodDays, 1) : null,
            'closed_without_date' => $closedWithoutDate,
            'untracked' => $untracked,
        ];
    }
}

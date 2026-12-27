<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseDeadlineService;
use App\Support\AlertsCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class AlertController extends Controller
{
    /**
     * The deadlines that need attention, worst first.
     *
     * The full work queue, also summarized on the case-handling dashboards.
     *
     * Role scoping is CaseModel::scopeVisibleTo(), the same scope /cases uses —
     * an investigator sees their own cases, a supervisor sees the office. There
     * is no per-case decision to make on a list page, so no policy class, the
     * same call /workload makes.
     *
     * @return Renderable|RedirectResponse
     */
    public function index(Request $request, CaseDeadlineService $deadlines)
    {
        $today = CarbonImmutable::today();
        $calendarMonth = $request->query('view') === 'calendar'
            ? AlertsCalendar::month($request->query('month')) ?? $today->startOfMonth()
            : null;
        $monthKey = $calendarMonth?->format('Y-m');

        $rawUrgency = $request->query('urgency');
        $urgencyFilter = is_string($rawUrgency) && in_array($rawUrgency, [
            CaseDeadlineService::STATUS_OVERDUE,
            CaseDeadlineService::STATUS_DUE_SOON,
        ], true) ? $rawUrgency : null;

        $investigatorFilter = $request->user()->isSupervisor()
            ? filter_var($request->query('investigator_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null
            : null;

        $investigators = $request->user()->isSupervisor()
            ? User::query()
                ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
                ->approved()
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name'])
            : collect();

        // ponytail: every active case in the office is still loaded and
        // classified in PHP per request — pagination below caps only what
        // renders, not the query. Classified in PHP rather than SQL because
        // the milestone deadline is COALESCE(stored column, date_of_docket +
        // N days): MySQL wants DATE_ADD(...), SQLite wants date(..., '+N
        // days'), tests only run SQLite and production only runs MySQL, so
        // that branch would ship untested. It would also restate the
        // discharge rules and the SIXTY_DAY_ENABLED gate outside
        // CaseDeadlineService, which CLAUDE.md forbids. Push the COALESCE
        // into driver-aware SQL if the loaded set itself stops fitting.
        $cases = CaseModel::query()
            ->visibleTo($request->user())
            ->active()
            ->when($investigatorFilter !== null, fn ($query) => $query->where('investigator_id', $investigatorFilter))
            ->with(['timeline', 'investigator'])
            ->get();

        $counts = [
            CaseDeadlineService::STATUS_OVERDUE => 0,
            CaseDeadlineService::STATUS_DUE_SOON => 0,
            CaseDeadlineService::STATUS_ON_TRACK => 0,
        ];

        $rows = [];
        $entriesByDay = [];
        $untracked = 0;

        foreach ($cases as $case) {
            $case->timeline?->setRelation('case', $case);
            $milestones = $deadlines->statusesFor($case->timeline, $today);

            // No timeline row, or one with no date of docket: there is nothing
            // to count from. Reported separately rather than folded into "on
            // track", which would claim a case is fine that was never measured.
            if ($milestones === []) {
                $untracked++;

                continue;
            }

            // The milestone with the least time left is both the one to show and
            // the one that decides the case's state: overdue runs negative, due
            // soon spans nought to the warning window, on track is past it. So
            // one sort answers both questions and they cannot disagree.
            $driver = $deadlines->nextOutstandingFor($case->timeline, $today);

            // Every milestone discharged — the case has filed everything it owes
            // and belongs with the cases that need nothing done.
            $status = $driver['status'] ?? CaseDeadlineService::STATUS_ON_TRACK;

            $counts[$status]++;

            // The table is the work queue, so on-track cases stay in the tile
            // count and off the list.
            if ($calendarMonth === null && $status !== CaseDeadlineService::STATUS_ON_TRACK) {
                if ($urgencyFilter === null || $status === $urgencyFilter) {
                    $rows[] = ['case' => $case, 'milestone' => $driver];
                }
            }

            if ($calendarMonth !== null) {
                foreach ($milestones as $milestone) {
                    if ($milestone['status'] !== CaseDeadlineService::STATUS_SUBMITTED && $milestone['deadline']->format('Y-m') === $monthKey) {
                        $entriesByDay[$milestone['deadline']->toDateString()][] = ['case' => $case, 'milestone' => $milestone];
                    }
                }
            }
        }

        $summary = [
            'calendarMonth' => $calendarMonth,
            'overdueCount' => $counts[CaseDeadlineService::STATUS_OVERDUE],
            'dueSoonCount' => $counts[CaseDeadlineService::STATUS_DUE_SOON],
            'onTrackCount' => $counts[CaseDeadlineService::STATUS_ON_TRACK],
            'trackedCount' => array_sum($counts),
            'untrackedCount' => $untracked,
            'unclassifiedCount' => $cases->whereNull('is_torture_case')->count(),
            'urgencyFilter' => $urgencyFilter,
            'investigatorFilter' => $investigatorFilter,
            'investigators' => $investigators,
        ];

        if ($calendarMonth !== null) {
            ksort($entriesByDay);
            $selectedDay = AlertsCalendar::day($calendarMonth, $request->query('day'))
                ?? AlertsCalendar::day($calendarMonth, $today->toDateString())
                ?? AlertsCalendar::day($calendarMonth, array_key_first($entriesByDay));

            $days = array_map(fn (int $day) => $calendarMonth->day($day), range(1, $calendarMonth->daysInMonth));
            $days = array_pad($days, -($calendarMonth->dayOfWeek + count($days)), null);
            $weeks = array_chunk(array_pad($days, (int) ceil(count($days) / 7) * 7, null), 7);

            return view('alerts.index', $summary + [
                'today' => $today,
                'previousMonth' => $calendarMonth->subMonth(),
                'nextMonth' => $calendarMonth->addMonth(),
                'weeks' => $weeks,
                'selectedDay' => $selectedDay,
                'entriesByDay' => $entriesByDay,
                'monthCount' => array_sum(array_map('count', $entriesByDay)),
            ]);
        }

        usort($rows, fn (array $a, array $b) => [$a['milestone']['days_remaining'], $a['case']->id] <=> [$b['milestone']['days_remaining'], $b['case']->id]);

        // In-memory pagination over the classified rows — see the ponytail:
        // comment above for why this isn't a query-level paginate().
        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $resumeCaseId = $request->user()->isSupervisor()
            ? filter_var($request->query('resume_case'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($resumeCaseId && $page > max(1, (int) ceil(count($rows) / $perPage))) {
            return redirect(route('alerts.index', ['resume_case' => $resumeCaseId]).'#alerts-resume');
        }

        $rows = new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('resume_case')]
        );

        return view('alerts.index', $summary + [
            'rows' => $rows,
            'resumeCaseId' => $resumeCaseId,
            'resumeOnPage' => $resumeCaseId && $rows->getCollection()->contains(fn ($row) => $row['case']->id === $resumeCaseId),
        ]);
    }
}

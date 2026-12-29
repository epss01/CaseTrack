<?php

namespace App\Http\Controllers;

use App\Models\CaseModel;
use App\Models\Role;
use App\Models\User;
use App\Services\CaseDeadlineService;
use App\Support\AlertsCalendar;
use App\Support\MultiValueFilter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class AlertController extends Controller
{
    public function index(Request $request, CaseDeadlineService $deadlines)
    {
        $today = CarbonImmutable::today();
        $calendarMonth = $request->query('view') === 'calendar'
            ? AlertsCalendar::month($request->query('month')) ?? $today->startOfMonth()
            : null;
        $monthKey = $calendarMonth?->format('Y-m');

        $allowedUrgencies = [
            CaseDeadlineService::STATUS_OVERDUE,
            CaseDeadlineService::STATUS_DUE_SOON,
        ];
        $urgencyFilters = array_values(array_intersect(
            MultiValueFilter::strings($request->query('urgency')),
            $allowedUrgencies
        ));
        $urgencyFilter = count($urgencyFilters) === 1 ? $urgencyFilters[0] : null;

        $investigatorFilters = $request->user()->isSupervisor()
            ? MultiValueFilter::positiveInts($request->query('investigator_id'))
            : [];
        $investigatorFilter = count($investigatorFilters) === 1 ? $investigatorFilters[0] : null;

        $investigators = $request->user()->isSupervisor()
            ? User::query()
                ->whereRelation('role', 'role_name', Role::INVESTIGATOR)
                ->approved()
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name'])
            : collect();
        $cases = CaseModel::query()
            ->visibleTo($request->user())
            ->active()
            ->when($investigatorFilters !== [], fn ($query) => $query->whereIn('investigator_id', $investigatorFilters))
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

            if ($milestones === []) {
                $untracked++;

                continue;
            }

            $driver = $deadlines->nextOutstandingFor($case->timeline, $today);

            $status = $driver['status'] ?? CaseDeadlineService::STATUS_ON_TRACK;

            $counts[$status]++;

            if ($calendarMonth === null && $status !== CaseDeadlineService::STATUS_ON_TRACK) {
                if ($urgencyFilters === [] || in_array($status, $urgencyFilters, true)) {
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
            'urgencyFilters' => $urgencyFilters,
            'investigatorFilter' => $investigatorFilter,
            'investigatorFilters' => $investigatorFilters,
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

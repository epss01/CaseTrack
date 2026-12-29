@php
    $monthKey = $calendarMonth->format('Y-m');
    $selectedKey = $selectedDay?->toDateString();
    $selectedEntries = $entriesByDay[$selectedKey] ?? [];
    $calendarExtra = array_filter([
        'investigator_id' => \App\Support\MultiValueFilter::collapse($investigatorFilters ?? ($investigatorFilter ? [$investigatorFilter] : [])),
    ], fn ($v) => $v !== null);
@endphp

<div class="alerts-calendar-layout">
    <div class="card mb-3 mb-xl-0">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h2 id="alerts-calendar" class="h5 mb-0" tabindex="-1">{{ $calendarMonth->translatedFormat('F Y') }}</h2>
                <p class="small text-muted mb-0 mt-1">
                    {{ $monthCount ? trans_choice('{1} :n outstanding milestone|:n outstanding milestones', $monthCount, ['n' => $monthCount]) : __('No outstanding milestones fall in this month.') }}
                </p>
            </div>
            <nav class="btn-group alerts-calendar-actions" aria-label="{{ __('Calendar month') }}">
                @if ($previousMonth->year >= 1)
                    <a class="btn btn-outline-secondary alerts-calendar-arrow"
                       href="{{ route('alerts.index', array_merge($calendarExtra, ['view' => 'calendar', 'month' => $previousMonth->format('Y-m')])) }}#alerts-calendar"
                       aria-label="{{ __('Previous month') }}" title="{{ __('Previous month') }}">
                        @include('partials.icon', ['name' => 'chevron-left'])
                    </a>
                @endif
                <a class="btn btn-outline-secondary"
                   href="{{ route('alerts.index', array_merge($calendarExtra, ['view' => 'calendar', 'month' => $today->format('Y-m'), 'day' => $today->toDateString()])) }}#alerts-day">
                    {{ __('Today') }}
                </a>
                @if ($nextMonth->year <= 9999)
                    <a class="btn btn-outline-secondary alerts-calendar-arrow"
                       href="{{ route('alerts.index', array_merge($calendarExtra, ['view' => 'calendar', 'month' => $nextMonth->format('Y-m')])) }}#alerts-calendar"
                       aria-label="{{ __('Next month') }}" title="{{ __('Next month') }}">
                        @include('partials.icon', ['name' => 'chevron-right'])
                    </a>
                @endif
            </nav>
        </div>

        <table class="table table-bordered mb-0 alerts-calendar" aria-labelledby="alerts-calendar">
            <thead class="table-light">
                <tr>
                    @foreach (['Sunday' => 'Sun', 'Monday' => 'Mon', 'Tuesday' => 'Tue', 'Wednesday' => 'Wed', 'Thursday' => 'Thu', 'Friday' => 'Fri', 'Saturday' => 'Sat'] as $weekday => $short)
                        <th scope="col" class="px-0 text-center text-nowrap small"><span class="visually-hidden">{{ __($weekday) }}</span><span aria-hidden="true">{{ __($short) }}</span></th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($weeks as $week)
                    <tr>
                        @foreach ($week as $day)
                            @php
                                $dayKey = $day?->toDateString();
                                $entries = $entriesByDay[$dayKey] ?? [];
                                $selected = $day !== null && $selectedKey === $dayKey;
                                $isToday = $day !== null && $dayKey === $today->toDateString();
                                $hasOverdue = collect($entries)->contains(fn ($e) => $e['milestone']['status'] === \App\Services\CaseDeadlineService::STATUS_OVERDUE);
                                $hasDueSoon = ! $hasOverdue && collect($entries)->contains(fn ($e) => $e['milestone']['status'] === \App\Services\CaseDeadlineService::STATUS_DUE_SOON);
                            @endphp
                            <td @class(['p-0 align-top', 'table-light' => $day === null])>
                                @if ($entries || $selected)
                                    <a @class([
                                            'alerts-calendar__day',
                                            'alerts-calendar__day--interactive',
                                            'is-selected' => $selected,
                                            'is-today' => $isToday,
                                            'has-overdue' => $hasOverdue,
                                            'has-due-soon' => $hasDueSoon,
                                        ])
                                        href="{{ route('alerts.index', array_merge($calendarExtra, ['view' => 'calendar', 'month' => $monthKey, 'day' => $dayKey])) }}#alerts-day"
                                        aria-label="{{ $day->translatedFormat('l, j F Y') }}, {{ trans_choice('{1} :n milestone|:n milestones', count($entries), ['n' => count($entries)]) }}{{ $isToday ? ', '.__('Today') : '' }}"
                                        @if ($selected) aria-current="date" @endif>
                                        <span class="alerts-calendar__day-top">
                                            <span class="fw-semibold">{{ $day->day }}</span>
                                            @if (count($entries) > 0)
                                                <span @class([
                                                    'alerts-calendar__count',
                                                    'alerts-calendar__count--overdue' => $hasOverdue,
                                                    'alerts-calendar__count--due-soon' => $hasDueSoon,
                                                ])>{{ count($entries) }}</span>
                                            @endif
                                        </span>
                                        @foreach (array_slice($entries, 0, 2) as $entry)
                                            <span class="d-none d-lg-block small lh-sm mt-1 text-start alerts-calendar__preview">
                                                <span class="d-block text-truncate fw-semibold">{{ $entry['case']->docket_no }}</span>
                                                <span class="d-block text-truncate">{{ __($entry['milestone']['label']) }}</span>
                                            </span>
                                        @endforeach
                                    </a>
                                @elseif ($day !== null)
                                    <span @class(['alerts-calendar__day', 'is-today' => $isToday])>{{ $day->day }}@if ($isToday)<span class="visually-hidden"> {{ __('Today') }}</span>@endif</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>

        @if ($untrackedCount > 0)
            <div class="card-body pt-2">
                @include('partials.unassessable-deadlines')
            </div>
        @endif
    </div>

    @if ($selectedDay)
    <div class="card alerts-calendar-agenda">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
            <h2 id="alerts-day" class="h6 mb-0" tabindex="-1">
                {{ $selectedDay->translatedFormat('l, j F Y') }}
            </h2>
            <span class="badge badge-soft-slate">{{ count($selectedEntries) }}</span>
        </div>
        <div class="card-body alerts-calendar-actions">
            @if ($selectedEntries)
                <ul class="list-group list-group-flush">
                    @foreach ($selectedEntries as $entry)
                        <li class="list-group-item px-0 py-3">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                                <a class="fw-semibold text-break"
                                   href="{{ route('cases.show', [$entry['case'], 'alerts_month' => $monthKey, 'alerts_day' => $selectedKey]) }}"
                                   data-case-drawer
                                   data-drawer-tab="timeline"
                                   data-drawer-docket="{{ $entry['case']->docket_no }}"
                                   data-drawer-title="{{ $entry['case']->case_title }}">
                                    {{ $entry['case']->docket_no }}
                                </a>
                                @include('partials.deadline-badge', ['status' => $entry['milestone']['status']])
                            </div>
                            <p class="small mb-1 text-break">{{ $entry['case']->case_title }}</p>
                            <p class="small text-muted mb-0">{{ __($entry['milestone']['label']) }}</p>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-muted mb-0">{{ __('No outstanding milestones fall on this day.') }}</p>
            @endif
        </div>
    </div>
    @endif
</div>

@php
    $monthKey = $calendarMonth->format('Y-m');
    $selectedKey = $selectedDay?->toDateString();
    $selectedEntries = $entriesByDay[$selectedKey] ?? [];
@endphp

<div class="card mb-3">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 id="alerts-calendar" class="h5 mb-0" tabindex="-1">{{ $calendarMonth->translatedFormat('F Y') }}</h2>
            <p class="small text-muted mb-0">
                {{ $monthCount ? trans_choice('{1} :n outstanding milestone|:n outstanding milestones', $monthCount, ['n' => $monthCount]) : __('No outstanding milestones fall in this month.') }}
            </p>
        </div>
        <nav class="d-flex flex-wrap gap-2 alerts-calendar-actions" aria-label="{{ __('Calendar month') }}">
            @if ($previousMonth->year >= 1)
                <a class="btn btn-outline-primary" href="{{ route('alerts.index', ['view' => 'calendar', 'month' => $previousMonth->format('Y-m')]) }}#alerts-calendar">{{ __('Previous') }}</a>
            @endif
            <a class="btn btn-outline-primary" href="{{ route('alerts.index', ['view' => 'calendar', 'month' => $today->format('Y-m'), 'day' => $today->toDateString()]) }}#alerts-day">{{ __('Today') }}</a>
            @if ($nextMonth->year <= 9999)
                <a class="btn btn-outline-primary" href="{{ route('alerts.index', ['view' => 'calendar', 'month' => $nextMonth->format('Y-m')]) }}#alerts-calendar">{{ __('Next') }}</a>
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
                        @endphp
                        <td @class(['p-0 align-top', 'table-light' => $day === null])>
                            @if ($entries || $selected)
                                <a class="btn {{ $selected ? 'btn-primary' : 'btn-outline-primary' }} alerts-calendar__day"
                                    href="{{ route('alerts.index', ['view' => 'calendar', 'month' => $monthKey, 'day' => $dayKey]) }}#alerts-day"
                                    aria-label="{{ $day->translatedFormat('l, j F Y') }}, {{ trans_choice('{1} :n milestone|:n milestones', count($entries), ['n' => count($entries)]) }}{{ $isToday ? ', '.__('Today') : '' }}"
                                    @if ($selected) aria-current="date" @endif>
                                    <span class="fw-semibold">{{ $day->day }}</span>
                                    <span class="small">
                                        <span class="d-lg-none">{{ count($entries) }}</span>
                                        <span class="d-none d-lg-inline">{{ trans_choice('{1} :n milestone|:n milestones', count($entries), ['n' => count($entries)]) }}</span>
                                    </span>
                                    @foreach (array_slice($entries, 0, 2) as $entry)
                                        <span class="d-none d-lg-block small lh-sm mt-1">
                                            <span class="d-block text-truncate fw-semibold">{{ $entry['case']->docket_no }}</span>
                                            <span class="d-block text-truncate">{{ __($entry['milestone']['label']) }}</span>
                                        </span>
                                    @endforeach
                                </a>
                            @elseif ($day !== null)
                                <span class="alerts-calendar__day">{{ $day->day }}@if ($isToday)<span class="visually-hidden"> {{ __('Today') }}</span>@endif</span>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($untrackedCount > 0)
        <div class="card-body pt-0">
            @include('partials.unassessable-deadlines')
        </div>
    @endif
</div>

@if ($selectedDay)
<div class="card">
    <div class="card-header">
        <h2 id="alerts-day" class="h5 mb-0" tabindex="-1">
            {{ $selectedDay->translatedFormat('l, j F Y') }}
        </h2>
    </div>
    <div class="card-body alerts-calendar-actions">
        @if ($selectedEntries)
            <ul class="list-group list-group-flush">
                @foreach ($selectedEntries as $entry)
                    <li class="list-group-item px-0 d-flex flex-wrap align-items-center gap-2">
                        <a class="btn btn-outline-primary text-break text-start" href="{{ route('cases.show', [$entry['case'], 'alerts_month' => $monthKey, 'alerts_day' => $selectedKey]) }}">
                            {{ $entry['case']->docket_no }}
                        </a>
                        <span>{{ __($entry['milestone']['label']) }}</span>
                        @include('partials.deadline-badge', ['status' => $entry['milestone']['status']])
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mb-0">{{ __('No outstanding milestones fall on this day.') }}</p>
        @endif
    </div>
</div>
@endif

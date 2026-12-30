@extends('layouts.app')

@section('title', __('Deadline Alerts'))

@php
    use App\Services\CaseDeadlineService;

    $user = Auth::user();
    $officeWide = $user->isSupervisor();
    $tableColumn = $officeWide ? 'd-none d-md-table-cell' : '';
    $investigatorFilters = $investigatorFilters ?? [];
    $urgencyFilters = $urgencyFilters ?? [];
    $baseFilterQuery = array_filter([
        'investigator_id' => $investigatorFilters !== [] ? $investigatorFilters : null,
    ], fn ($v) => $v !== null);

    $overdueActive = $calendarMonth === null && $urgencyFilters === [CaseDeadlineService::STATUS_OVERDUE];
    $dueSoonActive = $calendarMonth === null && $urgencyFilters === [CaseDeadlineService::STATUS_DUE_SOON];
    $allUrgentActive = $calendarMonth === null && $urgencyFilters === [];

    $urgencyOptions = [
        CaseDeadlineService::STATUS_OVERDUE => __('Overdue'),
        CaseDeadlineService::STATUS_DUE_SOON => __('Due soon'),
    ];
    $investigatorOptions = $investigators->mapWithKeys(fn ($inv) => [(string) $inv->id => $inv->full_name])->all();
    $alertsQuery = array_filter([
        'view' => $calendarMonth ? 'calendar' : null,
        'month' => $calendarMonth?->format('Y-m'),
        'urgency' => \App\Support\MultiValueFilter::collapse($urgencyFilters),
        'investigator_id' => \App\Support\MultiValueFilter::collapse($investigatorFilters),
    ], static fn ($v) => $v !== null);
    $alertChips = [];
    foreach ($urgencyFilters as $uVal) {
        $alertChips[] = [
            'label' => __('Urgency'),
            'value' => $urgencyOptions[$uVal] ?? $uVal,
            'removeUrl' => route('alerts.index', \App\Support\MultiValueFilter::withoutValue($alertsQuery, 'urgency', $uVal)),
        ];
    }
    foreach ($investigatorFilters as $invId) {
        $alertChips[] = [
            'label' => __('Investigator'),
            'value' => $investigators->firstWhere('id', $invId)?->full_name ?? __('Selected investigator'),
            'removeUrl' => route('alerts.index', \App\Support\MultiValueFilter::withoutValue($alertsQuery, 'investigator_id', (string) $invId)),
        ];
    }
@endphp

@section('content')
<div class="container-fluid container-wide alerts-page">
    <div class="row justify-content-center">
        <div class="col-12">
            @include('partials.unclassified-deadlines')

            <div class="page-heading page-heading--sticky alerts-header">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h1 class="mb-0">{{ __('Deadline Alerts') }}</h1>
                        <span class="role-pill">{{ $officeWide ? __('Office-wide') : __('My cases') }}</span>
                    </div>
                    <p class="text-muted small mb-0 mt-1">
                        {{ $user->office_region }} &middot; {{ now()->translatedFormat('l, d F Y') }}
                    </p>
                </div>

                <a href="{{ route('cases.index') }}" class="btn btn-outline-secondary">
                    {{ $officeWide ? __('All cases') : __('My cases') }}
                </a>
            </div>

            <div class="row row-cols-2 row-cols-lg-4 g-3 mb-3 alerts-triage-strip">
                <div class="col">
                    <a href="{{ route('alerts.index', $overdueActive ? $baseFilterQuery : array_merge($baseFilterQuery, ['urgency' => CaseDeadlineService::STATUS_OVERDUE])) }}"
                       class="triage-tile triage-tile--overdue @if ($overdueActive) is-active @endif"
                       @if ($overdueActive) aria-current="page" @endif>
                        <div class="stat-tile stat-tile--overdue">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'alert-triangle'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Overdue') }}</span>
                                <span class="stat-tile__value">{{ $overdueCount }}</span>
                                <span class="stat-tile__note">{{ $overdueActive ? __('Showing overdue · click to reset') : __('Filter overdue queue') }}</span>
                            </span>
                        </div>
                    </a>
                </div>

                <div class="col">
                    <a href="{{ route('alerts.index', $dueSoonActive ? $baseFilterQuery : array_merge($baseFilterQuery, ['urgency' => CaseDeadlineService::STATUS_DUE_SOON])) }}"
                       class="triage-tile triage-tile--due-soon @if ($dueSoonActive) is-active @endif"
                       @if ($dueSoonActive) aria-current="page" @endif>
                        <div class="stat-tile stat-tile--due-soon">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'clock'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Due soon') }}</span>
                                <span class="stat-tile__value">{{ $dueSoonCount }}</span>
                                <span class="stat-tile__note">{{ __('within :n days', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}</span>
                            </span>
                        </div>
                    </a>
                </div>

                <div class="col">
                    <div class="triage-tile triage-tile--static">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'check-circle'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('On track') }}</span>
                                <span class="stat-tile__value">{{ $onTrackCount }}</span>
                                <span class="stat-tile__note">{{ __('No evaluated deadlines overdue or due within :n days.', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}</span>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="col">
                    <a href="{{ route('alerts.index', $baseFilterQuery) }}"
                       class="triage-tile triage-tile--neutral @if ($allUrgentActive) is-active @endif">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'folder'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Cases tracked') }}</span>
                                <span class="stat-tile__value">{{ $trackedCount }}</span>
                                <span class="stat-tile__note">{{ __('View full urgent queue') }}</span>
                            </span>
                        </div>
                    </a>
                </div>
            </div>

            <div class="alerts-toolbar mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <nav class="btn-group alerts-calendar-actions" aria-label="{{ __('Alerts view') }}">
                        <a href="{{ route('alerts.index', $baseFilterQuery) }}"
                           class="btn {{ $calendarMonth ? 'btn-outline-secondary' : 'btn-primary' }}"
                           @unless ($calendarMonth) aria-current="page" @endunless>{{ __('List') }}</a>
                        <a href="{{ route('alerts.index', array_merge($baseFilterQuery, ['view' => 'calendar'])) }}"
                           class="btn {{ $calendarMonth ? 'btn-primary' : 'btn-outline-secondary' }}"
                           @if ($calendarMonth) aria-current="page" @endif>{{ __('Calendar') }}</a>
                    </nav>

                    @if ($calendarMonth === null)
                        <nav class="alerts-urgency-pills" aria-label="{{ __('Urgency filter') }}">
                            <a href="{{ route('alerts.index', $baseFilterQuery) }}"
                               class="btn btn-sm {{ $allUrgentActive ? 'btn-primary' : 'btn-outline-secondary' }}"
                               @if ($allUrgentActive) aria-current="page" @endif>
                                {{ __('All urgent') }} ({{ $overdueCount + $dueSoonCount }})
                            </a>
                            <a href="{{ route('alerts.index', array_merge($baseFilterQuery, ['urgency' => CaseDeadlineService::STATUS_OVERDUE])) }}"
                               class="btn btn-sm {{ $overdueActive ? 'btn-primary' : 'btn-outline-secondary' }}"
                               @if ($overdueActive) aria-current="page" @endif>
                                {{ __('Overdue') }} ({{ $overdueCount }})
                            </a>
                            <a href="{{ route('alerts.index', array_merge($baseFilterQuery, ['urgency' => CaseDeadlineService::STATUS_DUE_SOON])) }}"
                               class="btn btn-sm {{ $dueSoonActive ? 'btn-primary' : 'btn-outline-secondary' }}"
                               @if ($dueSoonActive) aria-current="page" @endif>
                                {{ __('Due soon') }} ({{ $dueSoonCount }})
                            </a>
                        </nav>
                    @endif
                </div>

                <form method="GET" action="{{ route('alerts.index') }}" class="alerts-multi-filter d-flex flex-wrap align-items-end gap-2">
                    @if ($calendarMonth)
                        <input type="hidden" name="view" value="calendar">
                        <input type="hidden" name="month" value="{{ $calendarMonth->format('Y-m') }}">
                    @else
                        <div class="alerts-multi-filter__field">
                            @include('partials.multi-select', [
                                'id' => 'alerts-urgency',
                                'name' => 'urgency',
                                'label' => __('Urgency'),
                                'placeholder' => __('All urgent'),
                                'options' => $urgencyOptions,
                                'selected' => $urgencyFilters,
                            ])
                        </div>
                    @endif
                    @if ($officeWide && $investigators->isNotEmpty())
                        <div class="alerts-multi-filter__field">
                            @include('partials.multi-select', [
                                'id' => 'alerts-investigator',
                                'name' => 'investigator_id',
                                'label' => __('Investigator'),
                                'placeholder' => __('All investigators'),
                                'options' => $investigatorOptions,
                                'selected' => $investigatorFilters,
                            ])
                        </div>
                    @endif
                    @if (! $calendarMonth || ($officeWide && $investigators->isNotEmpty()))
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-outline-primary">{{ __('Apply') }}</button>
                            @if ($investigatorFilters !== [] || $urgencyFilters !== [])
                                <a href="{{ route('alerts.index', $calendarMonth ? ['view' => 'calendar', 'month' => $calendarMonth->format('Y-m')] : []) }}"
                                   class="btn btn-outline-secondary">{{ __('Clear') }}</a>
                            @endif
                        </div>
                    @endif
                </form>
            </div>

            @if ($alertChips !== [])
                <div class="mb-3">
                    @include('partials.filter-summary', [
                        'activeChips' => $alertChips,
                        'activeFilters' => [],
                        'clearUrl' => route('alerts.index', $calendarMonth ? ['view' => 'calendar', 'month' => $calendarMonth->format('Y-m')] : []),
                    ])
                </div>
            @endif

            @if ($calendarMonth)
                @include('alerts.calendar')
            @else
            <div class="card">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="h6 mb-0" @if ($resumeCaseId && ! $resumeOnPage) id="alerts-resume" tabindex="-1" @endif>{{ __('Needs attention') }}</h2>
                        @if ($urgencyFilter === CaseDeadlineService::STATUS_OVERDUE)
                            <span class="badge badge-soft-red">{{ __('Overdue only') }}</span>
                        @elseif ($urgencyFilter === CaseDeadlineService::STATUS_DUE_SOON)
                            <span class="badge badge-soft-amber">{{ __('Due soon only') }}</span>
                        @endif
                    </div>
                    <span class="badge badge-soft-blue">{{ $rows->total() }}</span>
                </div>

                <div class="card-body">
                    @if ($rows->isEmpty())
                        @if ($rows->total() > 0)
                            @include('partials.empty-state', [
                                'title' => __('No results on this page'),
                                'description' => __('Results are available on another page.'),
                                'icon' => 'clock',
                                'actionUrl' => route('alerts.index', request()->except('page')),
                                'actionLabel' => __('Return to first page'),
                            ])
                        @elseif ($urgencyFilters !== [] || $investigatorFilters !== [])
                            @include('partials.empty-state', [
                                'title' => __('No matching alerts'),
                                'description' => __('No deadlines match the current filter selection.'),
                                'icon' => 'filter',
                                'actionUrl' => route('alerts.index'),
                                'actionLabel' => __('Show all urgent deadlines'),
                            ])
                        @else
                            @include('partials.empty-state', [
                                'title' => __('No tracked deadlines need attention'),
                                'description' => __('No tracked obligations are overdue or due within 14 days.'),
                                'icon' => 'check-circle',
                                'actionUrl' => route('cases.index'),
                                'actionLabel' => __('View cases'),
                            ])
                        @endif
                    @else
                        <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Deadline alerts') }}">
                            <table class="table table-striped align-middle table-data">
                                <caption class="visually-hidden">
                                    {{ __('Cases with a statutory deadline that has passed or falls within the next :n days, soonest first.', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}
                                </caption>
                                <thead>
                                    <tr>
                                        @if ($officeWide)
                                            <th scope="col" class="d-md-none">{{ __('Case and deadline') }}</th>
                                        @endif
                                        <th scope="col" class="{{ $tableColumn }}">{{ __('Docket No.') }}</th>
                                        <th scope="col" class="col-title {{ $tableColumn }}">{{ __('Title') }}</th>
                                        @if ($officeWide)
                                            <th scope="col" class="{{ $tableColumn }}">{{ __('Investigator') }}</th>
                                        @endif
                                        <th scope="col" class="{{ $tableColumn }}">{{ __('Milestone') }}</th>
                                        <th scope="col" class="{{ $tableColumn }}">{{ __('Deadline') }}</th>
                                        <th scope="col" class="{{ $tableColumn }}">{{ __('Due') }}</th>
                                        <th scope="col" class="{{ $tableColumn }}">{{ __('Alert') }}</th>
                                        <th scope="col" class="{{ $tableColumn }}"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($rows as $row)
                                        @php
                                            $case = $row['case'];
                                            $milestone = $row['milestone'];
                                            $remaining = $milestone['days_remaining'];
                                            $deadline = $milestone['deadline']->format('d M Y');
                                            $relativeTiming = match (true) {
                                                $remaining < 0 => trans_choice('{1} :n day late|[2,*] :n days late', abs($remaining), ['n' => abs($remaining)]),
                                                $remaining === 0 => __('Today'),
                                                default => trans_choice('{1} in :n day|[2,*] in :n days', $remaining, ['n' => $remaining]),
                                            };
                                            $caseUrl = route('cases.show', $officeWide ? [$case, 'alerts_page' => $rows->currentPage()] : $case);
                                        @endphp
                                        <tr @class([
                                            'row-pending table-danger' => $milestone['status'] === CaseDeadlineService::STATUS_OVERDUE,
                                        ]) @if ($resumeCaseId === $case->id) id="alerts-resume" tabindex="-1" @endif>
                                            @if ($officeWide)
                                                <td class="d-md-none">
                                                    <div class="fw-semibold text-break">{{ $case->docket_no }}</div>
                                                    <div class="mb-2 text-break">{{ $case->case_title }}</div>
                                                    <dl class="mb-2">
                                                        <dt>{{ __('Investigator') }}</dt>
                                                        <dd class="mb-2">@include('partials.investigator-pill', ['investigator' => $case->investigator, 'class' => 'investigator-pill--fluid'])</dd>
                                                        <dt>{{ __('Deadline') }}</dt>
                                                        <dd class="mb-0">
                                                            <div>{{ __($milestone['label']) }}</div>
                                                            {{ $deadline }} &middot; {{ $relativeTiming }}
                                                        </dd>
                                                    </dl>
                                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                        @include('partials.deadline-badge', ['status' => $milestone['status']])
                                                        <a href="{{ $caseUrl }}"
                                                           class="btn btn-sm btn-outline-primary"
                                                           data-case-drawer
                                                           data-drawer-tab="timeline"
                                                           data-drawer-docket="{{ $case->docket_no }}"
                                                           data-drawer-title="{{ $case->case_title }}">
                                                            {{ __('View') }}<span class="visually-hidden"> {{ __('case') }} {{ $case->docket_no }}</span>
                                                        </a>
                                                    </div>
                                                </td>
                                            @endif

                                            <td class="text-nowrap {{ $tableColumn }}">
                                                @if ($milestone['status'] === CaseDeadlineService::STATUS_OVERDUE)
                                                    <span class="row-flag row-flag--red">@include('partials.icon', ['name' => 'alert-triangle'])</span>
                                                @endif
                                                {{ $case->docket_no }}
                                            </td>
                                            <td class="col-title {{ $tableColumn }}">{{ $case->case_title }}</td>
                                            @if ($officeWide)
                                                <td class="{{ $tableColumn }}">@include('partials.investigator-pill', ['investigator' => $case->investigator])</td>
                                            @endif
                                            <td class="text-nowrap {{ $tableColumn }}">{{ __($milestone['label']) }}</td>
                                            <td class="text-nowrap {{ $tableColumn }}">{{ $deadline }}</td>
                                            <td class="text-nowrap {{ $tableColumn }}">{{ $relativeTiming }}</td>
                                            <td class="{{ $tableColumn }}">@include('partials.deadline-badge', ['status' => $milestone['status']])</td>
                                            <td class="text-end {{ $tableColumn }}">
                                                <a href="{{ $caseUrl }}"
                                                   class="btn btn-sm btn-outline-primary"
                                                   data-case-drawer
                                                   data-drawer-tab="timeline"
                                                   data-drawer-docket="{{ $case->docket_no }}"
                                                   data-drawer-title="{{ $case->case_title }}">
                                                    {{ __('View') }}<span class="visually-hidden"> {{ __('case') }} {{ $case->docket_no }}</span>
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{ $rows->links() }}
                    @endif

                    @include('partials.unassessable-deadlines')
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

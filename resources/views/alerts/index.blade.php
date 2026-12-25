@extends('layouts.app')

@section('title', __('Deadline Alerts'))

@php
    use App\Models\CaseModel;
    use App\Services\CaseDeadlineService;

    $user = Auth::user();
    $officeWide = $user->isSupervisor();
    $tableColumn = $officeWide ? 'd-none d-md-table-cell' : '';
@endphp

@section('content')
{{-- Wider than the app's default shell, matching /reports: this page is a
     table first, and .container's 1320px cap left a third of a wide screen
     empty. --}}
<div class="container-fluid container-wide alerts-page">
    <div class="row justify-content-center">
        <div class="col-12">
            @include('partials.unclassified-deadlines')

            {{-- What the page covers, and the caseload in four figures. Same
                 identity bar and stat tiles as the two dashboards: this is a
                 third view of the same caseload, not a different product. --}}
            <div class="identity-bar identity-bar--highlighted mb-3">
                <div class="identity-bar__heading d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <h1 class="identity-bar__title">
                            <span class="identity-bar__eyebrow">{{ __('Deadline Alerts') }}</span>
                            <span class="identity-bar__name">
                                {{ $officeWide ? __('Office-wide') : __('My cases') }}
                                <span class="role-pill">{{ $user->role?->role_name }}</span>
                            </span>
                        </h1>

                        <div class="identity-bar__meta">
                            {{ $user->office_region }} &middot; {{ now()->translatedFormat('l, d F Y') }}
                        </div>
                    </div>

                    <a href="{{ route('cases.index') }}" class="btn btn-sm btn-outline-primary">
                        {{ $officeWide ? __('All cases') : __('My cases') }}
                    </a>
                </div>

                <div class="identity-bar__divider"></div>

                <div class="row row-cols-2 row-cols-lg-4 g-3">
                    <div class="col">
                        <div class="stat-tile stat-tile--overdue">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'alert-triangle'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Overdue') }}</span>
                                <span class="stat-tile__value">{{ $overdueCount }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="col">
                        <div class="stat-tile stat-tile--due-soon">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'clock'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Due soon') }}</span>
                                <span class="stat-tile__value">{{ $dueSoonCount }}</span>
                                <span class="stat-tile__note">{{ __('within :n days', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="col">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'check-circle'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('On track') }}</span>
                                <span class="stat-tile__value">{{ $onTrackCount }}</span>
                                <span class="stat-tile__note">{{ __('No evaluated deadlines overdue or due within :n days.', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="col">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'folder'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Cases tracked') }}</span>
                                <span class="stat-tile__value">{{ $trackedCount }}</span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <nav class="btn-group mb-3 alerts-calendar-actions" aria-label="{{ __('Alerts view') }}">
                <a href="{{ route('alerts.index') }}" class="btn {{ $calendarMonth ? 'btn-outline-primary' : 'btn-primary' }}"
                    @unless ($calendarMonth) aria-current="page" @endunless>{{ __('List') }}</a>
                <a href="{{ route('alerts.index', ['view' => 'calendar']) }}" class="btn {{ $calendarMonth ? 'btn-primary' : 'btn-outline-primary' }}"
                    @if ($calendarMonth) aria-current="page" @endif>{{ __('Calendar') }}</a>
            </nav>

            @if ($calendarMonth)
                @include('alerts.calendar')
            @else
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0" @if ($resumeCaseId && ! $resumeOnPage) id="alerts-resume" tabindex="-1" @endif>{{ __('Needs attention') }}</h2>
                    <span class="badge badge-soft-blue">{{ $rows->total() }}</span>
                </div>

                <div class="card-body">
                    @if ($rows->isEmpty())
                        @if ($rows->total() > 0)
                            <h3 class="h6">{{ __('No results on this page') }}</h3>
                            <p>{{ __('Results are available on another page.') }}</p>
                            <a href="{{ route('alerts.index', request()->except('page')) }}">{{ __('Return to first page') }}</a>
                        @else
                            <h3 class="h6">{{ __('No tracked deadlines need attention') }}</h3>
                            <p>{{ __('No tracked obligations are overdue or due within 14 days.') }}</p>
                            <a href="{{ route('cases.index') }}">{{ __('View cases') }}</a>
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
                                                        <dd class="text-break">{{ $case->investigator?->full_name ?? '—' }}</dd>
                                                        <dt>{{ __('Deadline') }}</dt>
                                                        <dd class="mb-0">
                                                            <div>{{ __($milestone['label']) }}</div>
                                                            {{ $deadline }} &middot; {{ $relativeTiming }}
                                                        </dd>
                                                    </dl>
                                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                        @include('partials.deadline-badge', ['status' => $milestone['status']])
                                                        <a href="{{ $caseUrl }}" class="btn btn-sm btn-outline-primary">
                                                            {{ __('View') }}<span class="visually-hidden"> {{ __('case') }} {{ $case->docket_no }}</span>
                                                        </a>
                                                    </div>
                                                </td>
                                            @endif

                                            {{-- nowrap only where breaking the value costs more
                                                 than the width does: a docket number is an
                                                 identifier and reads badly split. A name is not,
                                                 and holding it on one line cost ~90px that the
                                                 title column was paying for. --}}
                                            <td class="text-nowrap {{ $tableColumn }}">
                                                @if ($milestone['status'] === CaseDeadlineService::STATUS_OVERDUE)
                                                    <span class="row-flag row-flag--red">@include('partials.icon', ['name' => 'alert-triangle'])</span>
                                                @endif
                                                {{ $case->docket_no }}
                                            </td>
                                            <td class="col-title {{ $tableColumn }}">{{ $case->case_title }}</td>
                                            @if ($officeWide)
                                                <td class="{{ $tableColumn }}">{{ $case->investigator?->full_name ?? '—' }}</td>
                                            @endif
                                            <td class="text-nowrap {{ $tableColumn }}">{{ __($milestone['label']) }}</td>
                                            <td class="text-nowrap {{ $tableColumn }}">{{ $deadline }}</td>
                                            <td class="text-nowrap {{ $tableColumn }}">{{ $relativeTiming }}</td>
                                            <td class="{{ $tableColumn }}">@include('partials.deadline-badge', ['status' => $milestone['status']])</td>
                                            <td class="text-end {{ $tableColumn }}">
                                                <a href="{{ $caseUrl }}" class="btn btn-sm btn-outline-primary">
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

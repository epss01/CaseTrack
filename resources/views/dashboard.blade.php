@extends('layouts.app')

@section('title', __('My Caseload'))

@php
    use App\Models\CaseModel;
    use App\Services\CaseDeadlineService;

    $user = Auth::user();
    $initials = mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1);
@endphp

@section('content')
<div class="container-fluid container-wide dashboard">
    <div class="row justify-content-center">
        <div class="col-12">
            @include('partials.unclassified-deadlines')

            @if (session('status'))
                <div class="alert alert-success" role="alert">
                    {{ session('status') }}
                </div>
            @endif

            <div class="identity-bar identity-bar--highlighted mb-4">
                <div class="identity-bar__heading d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="avatar-initials" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>

                        <div>
                            <h1 class="identity-bar__title">
                                <span class="identity-bar__eyebrow">{{ __('My Caseload') }}</span>
                                <span class="identity-bar__name">
                                    {{ $user->full_name }}
                                    <span class="role-pill">{{ $user->role?->role_name }}</span>
                                </span>
                            </h1>

                            <div class="identity-bar__meta">
                                {{ $user->office_region }} &middot; {{ now()->translatedFormat('l, d F Y') }}
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        @can('create', CaseModel::class)
                            <a href="{{ route('cases.create') }}" class="btn btn-sm btn-primary">{{ __('New Case') }}</a>
                        @endcan

                        <a href="{{ route('cases.index') }}" class="btn btn-sm btn-outline-primary">{{ __('My cases') }}</a>

                        <a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Reports') }}</a>
                    </div>
                </div>

                <div class="identity-bar__divider"></div>

                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
                    <div class="col">
                        <a href="{{ route('cases.index') }}" class="dashboard-kpi-link">
                            <div class="stat-tile stat-tile--primary">
                                <span>
                                    <span class="stat-tile__label">{{ __('Active cases') }}</span>
                                    <span class="stat-tile__value">{{ number_format($activeCount) }}</span>
                                    <span class="stat-tile__note">{{ __('Open assigned caseload') }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <a href="{{ route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_OVERDUE]) }}" class="dashboard-kpi-link">
                            <div class="stat-tile stat-tile--overdue">
                                <span>
                                    <span class="stat-tile__label">{{ __('Overdue') }}</span>
                                    <span class="stat-tile__value">{{ number_format($overdueCount) }}</span>
                                    <span class="stat-tile__note">{{ __('View overdue alerts') }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <a href="{{ route('alerts.index', ['urgency' => CaseDeadlineService::STATUS_DUE_SOON]) }}" class="dashboard-kpi-link">
                            <div class="stat-tile stat-tile--due-soon">
                                <span>
                                    <span class="stat-tile__label">{{ __('Due soon') }}</span>
                                    <span class="stat-tile__value">{{ number_format($dueSoonCount) }}</span>
                                    <span class="stat-tile__note">{{ __('Within :n days', ['n' => CaseDeadlineService::WARNING_WINDOW_DAYS]) }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <div class="stat-tile">
                            <span>
                                <span class="stat-tile__label">{{ __('Closed') }}</span>
                                <span class="stat-tile__value">{{ number_format($closedCount) }}</span>
                                <span class="stat-tile__note">{{ __('Total assigned: :total', ['total' => number_format($totalCount)]) }}</span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            @include('partials.needs-attention', ['officeWide' => false])

            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    @include('partials.dashboard-analytics-snapshot', [
                        'metrics' => $ytdMetrics,
                        'periodFrom' => $ytdFrom,
                        'periodTo' => $ytdTo,
                        'officeWide' => false,
                    ])
                </div>

                <div class="col-lg-4">
                    <div class="d-flex flex-column gap-4 h-100">
                        @include('partials.dashboard-case-profiles-card', [
                            'profileSummary' => $profileSummary,
                            'periodFrom' => $ytdFrom,
                            'periodTo' => $ytdTo,
                            'officeWide' => false,
                        ])

                        <section class="card flex-grow-1" aria-labelledby="investigator-status-heading">
                            <div class="card-body">
                                <h2 class="mb-3" id="investigator-status-heading">{{ __('Active caseload by status') }}</h2>

                                @if ($activeByStatus->isNotEmpty())
                                    @include('partials.status-distribution', [
                                        'counts' => $activeByStatus,
                                        'total' => $activeCount,
                                    ])
                                @else
                                    <p class="text-muted mb-0">{{ __('No active cases to break down by status.') }}</p>
                                @endif
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <section class="card" aria-labelledby="active-cases-heading">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="mb-0" id="active-cases-heading">{{ __('Active Cases') }}</h2>
                        <span class="badge badge-soft-blue">
                            @if ($activeCount > $activeCasePreviewLimit)
                                {{ __('Showing :shown of :total', ['shown' => count($activeCaseRows), 'total' => number_format($activeCount)]) }}
                            @else
                                {{ number_format($activeCount) }}
                            @endif
                        </span>
                    </div>
                    <a href="{{ route('cases.index') }}" class="btn btn-sm btn-outline-primary">{{ __('View all my cases') }}</a>
                </div>

                <div class="card-body">
                    @if ($activeCaseRows === [])
                        <h3 class="h6">{{ __('No active cases assigned to you') }}</h3>
                        <p>{{ __('Your active case list is empty. Closed cases remain available in My cases.') }}</p>
                        <a href="{{ route('cases.index') }}">{{ __('My cases') }}</a>
                    @else
                        <p class="text-muted small mb-3">
                            {{ __('Up to :limit active cases, ordered by earliest next deadline first.', ['limit' => $activeCasePreviewLimit]) }}
                        </p>

                        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="active-cases-heading">
                            <table class="table table-data align-middle mb-0">
                                <caption class="visually-hidden">
                                    {{ __('Your top active cases, ordered by earliest next deadline, with docket number, status, complexity, deadline status, and timeline dates.') }}
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Docket No.') }}</th>
                                        <th scope="col">{{ __('Title') }}</th>
                                        <th scope="col">{{ __('Status') }}</th>
                                        <th scope="col">{{ __('Complexity') }}</th>
                                        <th scope="col">{{ __('Next deadline') }}</th>
                                        <th scope="col">{{ __('Date of Docket') }}</th>
                                        <th scope="col">{{ __('Submission (120th Day)') }}</th>
                                        <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($activeCaseRows as $row)
                                        @php
                                            $case = $row['case'];
                                            $milestone = $row['milestone'];
                                            $deadlineStatus = $row['deadlineStatus'];
                                        @endphp
                                        <tr>
                                            <td class="text-nowrap">{{ $case->docket_no }}</td>
                                            <td class="col-title">{{ $case->case_title }}</td>
                                            <td>@include('cases.partials.status-badge', ['status' => $case->status])</td>
                                            <td>
                                                @include('cases.partials.weight-meter', ['weight' => $case->complexity_weight])
                                            </td>
                                            <td class="text-nowrap">
                                                @if ($deadlineStatus !== null)
                                                    @include('partials.deadline-badge', ['status' => $deadlineStatus])
                                                    @if ($milestone !== null)
                                                        <span class="cell-sub text-muted">
                                                            {{ $milestone['label'] }} &middot; {{ $milestone['deadline']->format('d M Y') }}
                                                        </span>
                                                    @endif
                                                @else
                                                    <span class="text-muted small">{{ __('Untracked') }}</span>
                                                @endif
                                            </td>
                                            <td class="text-nowrap">{{ $case->timeline?->date_of_docket?->format('d M Y') ?? '—' }}</td>
                                            <td class="text-nowrap">{{ $case->timeline?->submission_120th_day?->format('d M Y') ?? '—' }}</td>
                                            <td class="text-end">
                                                <a href="{{ route('cases.show', $case) }}"
                                                   class="btn btn-sm btn-outline-primary"
                                                   data-case-drawer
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
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

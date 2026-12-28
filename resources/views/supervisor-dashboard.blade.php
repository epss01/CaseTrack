@extends('layouts.app')

@section('title', __('Office Caseload'))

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
                                <span class="identity-bar__eyebrow">{{ __('Office Caseload') }}</span>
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

                        <a href="{{ route('cases.index') }}" class="btn btn-sm btn-outline-primary">{{ __('All cases') }}</a>

                        <a href="{{ route('workload.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Workload') }}</a>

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
                                    <span class="stat-tile__note">{{ __('Open office caseload') }}</span>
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
                                <span class="stat-tile__note">{{ __('Total cases: :total', ['total' => number_format($totalCount)]) }}</span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            @include('partials.needs-attention', ['officeWide' => true])

            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    @include('partials.dashboard-analytics-snapshot', [
                        'metrics' => $ytdMetrics,
                        'periodFrom' => $ytdFrom,
                        'periodTo' => $ytdTo,
                        'officeWide' => true,
                    ])
                </div>

                <div class="col-lg-4">
                    <div class="d-flex flex-column gap-4 h-100">
                        @include('partials.dashboard-case-profiles-card', [
                            'profileSummary' => $profileSummary,
                            'periodFrom' => $ytdFrom,
                            'periodTo' => $ytdTo,
                            'officeWide' => true,
                        ])

                        <section class="card flex-grow-1" aria-labelledby="supervisor-status-heading">
                            <div class="card-body">
                                @if ($activeByStatus->isNotEmpty())
                                    <h2 class="mb-3" id="supervisor-status-heading">{{ __('Office caseload by status') }}</h2>

                                    @include('partials.status-distribution', [
                                        'counts' => $activeByStatus,
                                        'total' => $activeCount,
                                    ])
                                @else
                                    <h2 class="mb-2" id="supervisor-status-heading">{{ __('No active office cases') }}</h2>
                                    <p class="text-muted mb-2">{{ __('There are no active cases in the office caseload.') }}</p>
                                    <a href="{{ route('cases.index') }}">{{ __('All cases') }}</a>
                                @endif
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            <section class="card" aria-labelledby="supervisor-workload-heading">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h2 class="mb-0" id="supervisor-workload-heading">{{ __('Team workload (WCS)') }}</h2>
                        <p class="text-muted small mb-0">
                            {{ __('Approved investigators ordered by lowest Workload Capacity Score (WCS). WCS suggests capacity; it never assigns automatically.') }}
                        </p>
                    </div>
                    <a href="{{ route('workload.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Manage workload') }}</a>
                </div>

                <div class="card-body">
                    @if ($workloadInvestigators->isEmpty())
                        <h3 class="h6">{{ __('No approved investigators available') }}</h3>
                        <p class="text-muted mb-0">{{ __('Workload appears here once Investigator accounts are approved.') }}</p>
                    @else
                        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="supervisor-workload-heading">
                            <table class="table table-data table-data--metrics align-middle mb-0">
                                <caption class="visually-hidden">
                                    {{ __('Investigators ordered by lowest Workload Capacity Score, with active case count, complexity sum, performance rating, and WCS.') }}
                                </caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Investigator') }}</th>
                                        <th scope="col" class="text-end">{{ __('Active Cases') }}</th>
                                        <th scope="col" class="text-end">{{ __('Complexity (ΣC)') }}</th>
                                        <th scope="col" class="text-end">{{ __('Rating (P)') }}</th>
                                        <th scope="col" class="text-end">{{ __('WCS') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($workloadInvestigators as $investigator)
                                        <tr>
                                            <td>
                                                <span class="fw-semibold">{{ $investigator->full_name }}</span>
                                                @if ($investigator->id === $suggestedInvestigatorId)
                                                    <span class="badge badge-soft-blue ms-1">{{ __('Suggested') }}</span>
                                                @endif
                                                @if (! $investigator->is_active)
                                                    <span class="badge badge-soft-slate ms-1">{{ __('Inactive') }}</span>
                                                @endif
                                            </td>
                                            <td class="text-end">{{ number_format($investigator->active_cases_count) }}</td>
                                            <td class="text-end">{{ number_format($investigator->active_complexity_sum ?? 0) }}</td>
                                            <td class="text-end">{{ number_format($investigator->performance_rating, 1) }}</td>
                                            <td class="text-end fw-semibold">{{ number_format($investigator->workloadCapacityScore(), 1) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($workloadTotalCount > $workloadInvestigators->count())
                            <p class="text-muted small mb-0 mt-3">
                                {{ __('Showing :shown of :total approved investigators.', ['shown' => $workloadInvestigators->count(), 'total' => number_format($workloadTotalCount)]) }}
                                <a href="{{ route('workload.index') }}">{{ __('View all in Workload') }}</a>
                            </p>
                        @endif
                    @endif
                </div>
            </section>
        </div>
    </div>
</div>
@endsection

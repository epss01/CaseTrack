@extends('layouts.app')

@section('title', __('Admin Dashboard'))

@php
    $user = Auth::user();
    $initials = mb_substr($user->first_name, 0, 1).mb_substr($user->last_name, 0, 1);

    $backupStateLabel = match ($backup['state']) {
        'current' => __('Current'),
        'stale' => __('Stale'),
        default => __('Unavailable'),
    };

    $backupHasFailure = ($backup['failure'] ?? null) !== null;
    $backupNeedsAttention = $backup['state'] !== 'current' || $backupHasFailure;
    $backupBadgeClass = $backupNeedsAttention ? 'badge-soft-amber' : 'badge-soft-blue';
    $backupBadgeLabel = $backup['state'] === 'current' && $backupHasFailure
        ? __('Current · failure retained')
        : $backupStateLabel;
    $backupKpiNote = $backupHasFailure
        ? __('Failure retained · check details')
        : __('Read-only operator check');
@endphp

@section('content')
<div class="container-fluid container-wide dashboard">
    <div class="row justify-content-center">
        <div class="col-12">
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif

            <div class="identity-bar identity-bar--highlighted mb-4">
                <div class="identity-bar__heading d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="avatar-initials" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>

                        <div>
                            <h1 class="identity-bar__title">
                                <span class="identity-bar__eyebrow">{{ __('Admin dashboard') }}</span>
                                <span class="identity-bar__name">
                                    {{ $user->full_name }}
                                    <span class="role-pill">{{ $user->role?->role_name }}</span>
                                </span>
                            </h1>

                            <div class="identity-bar__meta">
                                {{ $user->office_region }} &middot; {{ __('Registrations, accounts, audit log, and backup monitoring') }}
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('admin.registrations.index') }}" class="btn btn-sm btn-primary">{{ __('Registrations') }}</a>
                        <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Accounts') }}</a>
                        <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-sm btn-outline-primary">{{ __('Audit Log') }}</a>
                        <a href="{{ route('admin.backup-status') }}" class="btn btn-sm btn-outline-primary">{{ __('Backup status') }}</a>
                    </div>
                </div>

                <div class="identity-bar__divider"></div>

                <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3">
                    <div class="col">
                        <a href="{{ route('admin.registrations.index') }}" class="dashboard-kpi-link">
                            <div class="stat-tile {{ $pendingCount > 0 ? 'stat-tile--due-soon' : 'stat-tile--primary' }}">
                                <span>
                                    <span class="stat-tile__label">{{ __('Pending registrations') }}</span>
                                    <span class="stat-tile__value">{{ number_format($pendingCount) }}</span>
                                    <span class="stat-tile__note">{{ $pendingCount > 0 ? __('Awaiting review') : __('Queue clear') }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <a href="{{ route('admin.users.index') }}" class="dashboard-kpi-link">
                            <div class="stat-tile stat-tile--primary">
                                <span>
                                    <span class="stat-tile__label">{{ __('Active accounts') }}</span>
                                    <span class="stat-tile__value">{{ number_format($activeCount) }}</span>
                                    <span class="stat-tile__note">{{ __('Approved and enabled') }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <a href="{{ route('admin.users.index') }}" class="dashboard-kpi-link">
                            <div class="stat-tile">
                                <span>
                                    <span class="stat-tile__label">{{ __('Inactive accounts') }}</span>
                                    <span class="stat-tile__value">{{ number_format($inactiveCount) }}</span>
                                    <span class="stat-tile__note">{{ __('Deactivated accounts') }}</span>
                                </span>
                            </div>
                        </a>
                    </div>

                    <div class="col">
                        <a href="{{ route('admin.backup-status') }}" class="dashboard-kpi-link">
                            <div class="stat-tile {{ $backupNeedsAttention ? 'stat-tile--due-soon' : '' }}">
                                <span>
                                    <span class="stat-tile__label">{{ __('Backup status') }}</span>
                                    <span class="stat-tile__value dashboard-stat-value--text">{{ $backupStateLabel }}</span>
                                    <span class="stat-tile__note">{{ $backupKpiNote }}</span>
                                </span>
                            </div>
                        </a>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="d-flex flex-column gap-4">
                        <section class="card" aria-labelledby="admin-pending-heading">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <h2 class="mb-0" id="admin-pending-heading">{{ __('Awaiting review') }}</h2>
                                    <p class="text-muted small mb-0">{{ __('Up to five oldest pending registrations.') }}</p>
                                </div>
                                <a href="{{ route('admin.registrations.index') }}" class="btn btn-sm btn-primary">{{ __('Review registrations') }}</a>
                            </div>

                            <div class="card-body">
                                @if ($pending->isEmpty())
                                    <h3 class="h6">{{ __('No registrations awaiting review') }}</h3>
                                    <p class="text-muted mb-2">{{ __('There are no pending registration requests to review.') }}</p>
                                    <a href="{{ route('admin.users.index') }}">{{ __('Accounts') }}</a>
                                @else
                                    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="admin-pending-heading">
                                        <table class="table table-data align-middle mb-0">
                                            <caption class="visually-hidden">{{ __('Oldest registrations awaiting review') }}</caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">{{ __('Name') }}</th>
                                                    <th scope="col">{{ __('Requested role') }}</th>
                                                    <th scope="col">{{ __('Submitted') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($pending as $registration)
                                                    <tr>
                                                        <td>{{ $registration->full_name }}</td>
                                                        <td>{{ $registration->role->role_name }}</td>
                                                        <td class="text-nowrap">{{ $registration->created_at->format('d M Y') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        </section>

                        <section class="card" aria-labelledby="admin-audit-heading">
                            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <h2 class="mb-0" id="admin-audit-heading">{{ __('Recent audit activity') }}</h2>
                                    <p class="text-muted small mb-0">{{ __('Five latest recorded audit events (metadata only; no case records).') }}</p>
                                </div>
                                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-sm btn-outline-primary">{{ __('View audit log') }}</a>
                            </div>

                            <div class="card-body">
                                @if ($recentLogs->isEmpty())
                                    <h3 class="h6">{{ __('No audit entries recorded') }}</h3>
                                    <p class="text-muted mb-0">{{ __('Audit entries will appear here when recorded actions occur.') }}</p>
                                @else
                                    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="admin-audit-heading">
                                        <table class="table table-data align-middle mb-0">
                                            <caption class="visually-hidden">{{ __('Latest five audit log entries showing timestamp, actor, action, and target user.') }}</caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">{{ __('Timestamp') }}</th>
                                                    <th scope="col">{{ __('Actor') }}</th>
                                                    <th scope="col">{{ __('Action') }}</th>
                                                    <th scope="col">{{ __('Target') }}</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($recentLogs as $log)
                                                    <tr>
                                                        <td class="text-nowrap">{{ $log->timestamp->format('d M Y H:i') }}</td>
                                                        <td>{{ $log->user?->full_name ?? __('(deleted user)') }}</td>
                                                        <td><code>{{ $log->action_performed }}</code></td>
                                                        <td>{{ $log->targetUser?->full_name ?? '—' }}</td>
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

                <div class="col-lg-5">
                    <section class="card h-100" aria-labelledby="admin-backup-heading">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div class="d-flex align-items-center gap-2">
                                <h2 class="mb-0" id="admin-backup-heading">{{ __('Backup status') }}</h2>
                                <span class="badge {{ $backupBadgeClass }}">{{ $backupBadgeLabel }}</span>
                            </div>
                            <a href="{{ route('admin.backup-status') }}" class="btn btn-sm btn-outline-primary">{{ __('Full status') }}</a>
                        </div>

                        <div class="card-body d-flex flex-column">
                            @if ($backup['state'] === 'unavailable')
                                <div class="alert alert-warning mb-3">
                                    <h3 class="h6 mb-1">{{ __('Status unavailable') }}</h3>
                                    <p class="small mb-0">
                                        {{ __('An authenticated operator result could not be confirmed. Ask the operator to check the status service. Recovery readiness is unconfirmed.') }}
                                    </p>
                                </div>
                            @else
                                <div class="alert {{ $backup['state'] === 'stale' ? 'alert-warning' : 'alert-secondary' }} mb-3">
                                    <h3 class="h6 mb-1">
                                        {{ $backup['state'] === 'stale' ? __('Old result — current status unconfirmed') : __('Authenticated operator result') }}
                                    </h3>
                                    <p class="small mb-0">
                                        {{ __('Operator checked at') }} <time datetime="{{ $backup['checked_at'] }}">{{ $backup['checked_at'] }}</time>
                                        (UTC; {{ $backup['age_minutes'] }} {{ __('minutes ago') }}).
                                    </p>
                                </div>

                                <p class="text-muted small mb-3">
                                    {{ __('Capture, verified copy, and accepted restore drill are recorded separately. One passing outcome does not confirm the others.') }}
                                </p>

                                <dl class="dashboard-backup-list mb-3">
                                    <div>
                                        <dt>{{ __('Last completed capture') }}</dt>
                                        <dd>
                                            @if ($backup['capture_at'])
                                                {{ $backup['capture_at'] }}
                                                <span class="text-muted">({{ $backup['capture_age_minutes'] }} {{ __('min ago') }})</span>
                                            @else
                                                {{ __('Not recorded') }}
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Last verified copy') }}</dt>
                                        <dd>
                                            @if ($backup['copy_at'])
                                                {{ $backup['copy_at'] }}
                                                <span class="text-muted">({{ $backup['copy_age_minutes'] }} {{ __('min ago') }})</span>
                                            @else
                                                {{ __('Not recorded') }}
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Last accepted restore drill') }}</dt>
                                        <dd>
                                            @if ($backup['drill_at'])
                                                {{ $backup['drill_at'] }}
                                                <span class="text-muted">({{ $backup['drill_age_minutes'] }} {{ __('min ago') }})</span>
                                            @else
                                                {{ __('Not recorded') }}
                                            @endif
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Latest retained failure') }}</dt>
                                        <dd>
                                            @if ($backup['failure'])
                                                <strong>{{ $backup['failure'] }}</strong> &mdash; {{ $backup['failure_at'] }}
                                                @if ($backup['failure_age_minutes'] !== null)
                                                    <span class="text-muted">({{ $backup['failure_age_minutes'] }} {{ __('min ago') }})</span>
                                                @endif
                                            @else
                                                {{ __('None recorded; this does not confirm recovery readiness.') }}
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                            @endif

                            <p class="text-muted small mb-0 mt-auto pt-2 border-top">
                                {{ __('Read-only monitoring for operator follow-up. This view performs no backup, database, or recovery operations.') }}
                            </p>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

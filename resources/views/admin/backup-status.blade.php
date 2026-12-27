@extends('layouts.app')

@section('title', __('Backup status'))

@section('content')
<div class="container-fluid container-wide">
    <div class="page-heading">
        <div>
            <h1>{{ __('Backup status') }}</h1>
            <p class="text-muted mb-0">{{ __('Read-only operator results for this local installation. Contact the operator when a result is missing, old or failed.') }}</p>
        </div>
    </div>

    @if ($backup['state'] === 'unavailable')
        <div class="alert alert-warning">
            <h2 class="h5">{{ __('Status unavailable') }}</h2>
            <p class="mb-0">{{ __('An authenticated operator result could not be confirmed. Ask the operator to check the status service. Recovery readiness is unconfirmed.') }}</p>
        </div>
    @else
        <div class="alert {{ $backup['state'] === 'stale' ? 'alert-warning' : 'alert-secondary' }}">
            <h2 class="h5">{{ $backup['state'] === 'stale' ? __('Old result — current status unconfirmed') : __('Authenticated operator result') }}</h2>
            <p class="mb-1">{{ __('Operator checked at') }} <time datetime="{{ $backup['checked_at'] }}">{{ $backup['checked_at'] }}</time> (UTC; {{ $backup['age_minutes'] }} {{ __('minutes ago') }}).</p>
            <p class="mb-0">{{ __('Results become unconfirmed after 15 minutes. This check interval is separate from the backup frequency.') }}</p>
        </div>
        <section class="card mb-4" aria-labelledby="recorded-results">
            <div class="card-body">
                <h2 class="h5 mb-3" id="recorded-results">{{ __('Recorded outcomes') }}</h2>
                <p class="text-muted">{{ __('These are separate recorded outcomes and may refer to different captures. A completed capture alone does not confirm a verified copy or a successful restore drill. All times are UTC.') }}</p>
                <dl class="row mb-0">
                    <dt class="col-md-4">{{ __('Last completed capture') }}</dt>
                    <dd class="col-md-8">{{ $backup['capture_at'] ?? __('No completed capture recorded') }}@if ($backup['capture_at']) ({{ $backup['capture_age_minutes'] }} {{ __('minutes ago') }})@endif</dd>
                    <dt class="col-md-4">{{ __('Last verified copy') }}</dt>
                    <dd class="col-md-8">{{ $backup['copy_at'] ?? __('No verified copy recorded') }}@if ($backup['copy_at']) ({{ $backup['copy_age_minutes'] }} {{ __('minutes ago') }})@endif</dd>
                    <dt class="col-md-4">{{ __('Last accepted restore drill') }}</dt>
                    <dd class="col-md-8">{{ $backup['drill_at'] ?? __('No accepted restore drill recorded') }}@if ($backup['drill_at']) ({{ $backup['drill_age_minutes'] }} {{ __('minutes ago') }})@endif</dd>
                    <dt class="col-md-4">{{ __('Latest retained failure') }}</dt>
                    <dd class="col-md-8">
                        @if ($backup['failure'])
                            <strong>{{ $backup['failure'] }}</strong> — {{ $backup['failure_at'] }} ({{ $backup['failure_age_minutes'] }} {{ __('minutes ago') }})
                        @else
                            {{ __('No failure recorded; this does not confirm recovery readiness.') }}
                        @endif
                    </dd>
                </dl>
                <p class="mb-0 mt-2 text-muted">{{ __('An operator check does not clear a retained failure. Old results remain historical evidence only.') }}</p>
            </div>
        </section>
    @endif

    <section class="card mb-4" aria-labelledby="operator-follow-up">
        <div class="card-body">
            <h2 class="h5 mb-3" id="operator-follow-up">{{ __('Operator follow-up') }}</h2>
            <dl class="row mb-2">
                <dt class="col-md-4">{{ __('Operator') }}</dt>
                <dd class="col-md-8 text-break">{{ config('backup.operator') }}</dd>
                <dt class="col-md-4">{{ __('Deputy') }}</dt>
                <dd class="col-md-8 text-break">{{ config('backup.deputy') }}</dd>
            </dl>
            <p class="mb-0 text-break">{{ config('backup.escalation') }}</p>
        </div>
    </section>
    <section class="card" aria-labelledby="backup-limits">
        <div class="card-body">
            <h2 class="h5 mb-2" id="backup-limits">{{ __('Policy and local-only limits') }}</h2>
            <p class="mb-1"><strong>{{ __('Backup frequency not set') }}</strong></p>
            <p class="mb-2">{{ __('Backup frequency, retention, recovery point and recovery time targets are not configured. CHR office policy and operator responsibilities still require confirmation.') }}</p>
            <p class="mb-0">{{ __('Local-only results do not prove protection against loss of the whole computer or office. A separate verified copy and an accepted restore drill are needed; this page does not perform backup or recovery operations.') }}</p>
        </div>
    </section>
</div>
@endsection

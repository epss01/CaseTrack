@extends('layouts.app')

@section('title', __('Analytics'))

@php
    $user = Auth::user();
    $officeWide = $user->isSupervisor();
@endphp

@section('content')
<div class="container-fluid container-wide record-spacing">
    <div class="row justify-content-center">
        <div class="col-12">
            @include('reports.partials.navigation')
            <div class="page-heading">
                <div>
                    <div class="d-flex align-items-center gap-1">
                        <h1 class="mb-0">{{ __('Analytics') }}</h1>
                        @include('partials.info-toggle', ['helpId' => 'analytics-calculation-help', 'helpLabel' => __('How we calculate this')])
                    </div>
                    <p class="text-muted mb-0 mt-1">{{ $officeWide ? __('Office-wide') : __('My cases') }} · {{ $user->office_region }}</p>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-3">
                <p class="mb-0 text-muted">
                    {{ $periodFrom->translatedFormat('d M Y') }} &ndash; {{ $periodTo->translatedFormat('d M Y') }}
                    · {{ trans_choice('{1} :n day|[2,*] :n days', $metrics['period_days'], ['n' => $metrics['period_days']]) }}
                </p>
                    @include('reports.partials.filter-controls', ['panelId' => 'analytics-filters', 'clearUrl' => route('reports.analytics')])
                </div>
            </div>

            <div id="analytics-calculation-help" class="collapse">
                <div class="info-panel mb-4">
                    <p class="mb-2">{{ __('Resolved means the Final Investigation Report (FIR) was submitted. Closing a case does not record its FIR date.') }}</p>
                    <p class="mb-2">
                        <strong>{{ __('Clearance Rate:') }}</strong>
                        {{ __('cases resolved during the period divided by cases received during the period, multiplied by 100.') }}
                        {{ __('Above 100% means older cases were also resolved.') }}
                    </p>
                    <p class="mb-2">
                        <strong>{{ __('Disposition Time:') }}</strong>
                        {{ __('cases pending at the end of the period divided by cases resolved during the period, multiplied by the number of days in the period.') }}
                    </p>
                    <p class="mb-0">{{ __('The pie divides cases resolved during the period plus cases pending at its end into two shares. Percentages are rounded.') }}</p>
                </div>
            </div>

            <div id="analytics-filters" class="collapse @if ($errors->any()) show @endif">
            <div class="card filter-panel mb-4">
                <div class="card-body">
                    <form data-submit-feedback method="GET" action="{{ route('reports.analytics') }}">
                        <div class="filter-fields">
                            <div class="filter-field">
                                <label for="from" class="form-label">{{ __('Period from') }}</label>
                                <input type="date" class="form-control @error('from') is-invalid @enderror"
                                       id="from" name="from" value="{{ old('from', $filters['from']) }}">
                                @error('from')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-field">
                                <label for="to" class="form-label">{{ __('Period to') }}</label>
                                <input type="date" class="form-control @error('to') is-invalid @enderror"
                                       id="to" name="to" value="{{ old('to', $filters['to']) }}">
                                @error('to')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            @if ($officeWide)
                                <div class="filter-field">
                                    <label for="investigator_id" class="form-label">{{ __('Investigator') }}</label>
                                    <select class="form-select @error('investigator_id') is-invalid @enderror"
                                            id="investigator_id" name="investigator_id">
                                        <option value="">{{ __('All investigators') }}</option>
                                        @foreach ($investigators as $investigator)
                                            <option value="{{ $investigator->id }}"
                                                @selected(old('investigator_id', $filters['investigator_id'] ?? null) == $investigator->id)>
                                                {{ $investigator->full_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('investigator_id')
                                        <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                    @enderror
                                </div>
                            @endif

                            <div class="filter-field">
                                <label for="status" class="form-label">{{ __('Status') }}</label>
                                <input type="text" class="form-control @error('status') is-invalid @enderror"
                                       id="status" name="status" value="{{ old('status', $filters['status'] ?? '') }}"
                                       list="analytics-status-options" autocomplete="off">
                                <datalist id="analytics-status-options">
                                    @foreach ($statuses as $status)
                                        <option value="{{ $status }}"></option>
                                    @endforeach
                                </datalist>
                                @error('status')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-actions">
                                <a href="{{ route('reports.analytics') }}" class="btn btn-outline-secondary">
                                    {{ __('Clear filters') }}
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            </div>

            <div class="analytics-overview mb-4">
                <section class="analytics-lead" aria-labelledby="clearance-title">
                    <h2 id="clearance-title">{{ __('Clearance Rate') }}</h2>
                    <p class="analytics-lead__value">{{ $metrics['clearance_rate'] === null ? __('Not available') : number_format($metrics['clearance_rate'], 1).'%' }}</p>
                    <p class="mb-0">{{ $metrics['clearance_rate'] === null
                        ? __('No cases received in this period.')
                        : __('Cases resolved compared with cases received in this period.') }}</p>
                </section>
                <section class="analytics-context" aria-labelledby="disposition-title">
                    <h2 id="disposition-title">{{ __('Disposition Time') }}</h2>
                    <p class="analytics-value mb-2">{{ $metrics['disposition_days'] === null ? __('Not available') : __(':n days', ['n' => number_format($metrics['disposition_days'], 1)]) }}</p>
                    <p class="text-muted mb-0">{{ $metrics['disposition_days'] === null
                        ? __('No cases resolved in this period.')
                        : __('Backlog expressed in days at this period’s resolution rate. Not a completion forecast.') }}</p>
                </section>
            </div>

            <div class="row g-4 mb-4" aria-label="{{ __('Period totals') }}">
                @foreach ([
                    ['label' => __('Cases received'), 'value' => $metrics['incoming'], 'note' => __('Cases docketed in this period.')],
                    ['label' => __('Cases resolved'), 'value' => $metrics['resolved'], 'note' => __('Cases with an FIR submitted in this period.')],
                    ['label' => __('Backlog at period end'), 'value' => $metrics['pending'], 'note' => __('Cases pending on the end date.')],
                ] as $metric)
                    <div class="col-md-4">
                        <section class="card h-100">
                            <div class="card-body">
                                <h2 class="h6 mb-2">{{ $metric['label'] }}</h2>
                                <p class="analytics-value mb-2">{{ number_format($metric['value']) }}</p>
                                <p class="text-muted mb-0">{{ $metric['note'] }}</p>
                            </div>
                        </section>
                    </div>
                @endforeach
            </div>

            <div class="row g-4 mb-4">
                <div class="col-lg-8">
                    <figure class="card h-100 mb-0" aria-labelledby="flow-chart-title" aria-describedby="flow-chart-note">
                        <div class="card-body">
                            <h2 id="flow-chart-title">{{ __('Received versus resolved') }}</h2>
                            <p class="text-muted">{{ __('Cases received and resolved in this period.') }}</p>
                            @php
                                $chartMax = max(4, (int) ceil(max($metrics['incoming'], $metrics['resolved']) / 4) * 4);
                                $flowPayload = [
                                    'labels' => [__('Received'), __('Resolved · FIR submitted')],
                                    'values' => [$metrics['incoming'], $metrics['resolved']],
                                    'suggestedMax' => $chartMax,
                                ];
                            @endphp
                            <div data-ct-chart="flow" data-chart-payload='@json($flowPayload)'>
                                <div class="ct-chart-stage ct-chart-stage--flow" aria-hidden="true">
                                    <canvas></canvas>
                                </div>
                                <div class="ct-chart-fallback">
                                    @foreach ([__('Received') => 'incoming', __('Resolved · FIR submitted') => 'resolved'] as $label => $key)
                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between gap-3 mb-2">
                                                <span>{{ $label }}</span>
                                                <strong>{{ number_format($metrics[$key]) }}</strong>
                                            </div>
                                            <div class="analytics-bar-track" aria-hidden="true">
                                                <div class="analytics-bar {{ $key === 'resolved' ? 'analytics-bar--resolved' : '' }}" style="width: {{ $metrics[$key] / $chartMax * 100 }}%"></div>
                                            </div>
                                        </div>
                                    @endforeach
                                    <div class="d-flex justify-content-between text-muted small" aria-hidden="true">
                                        @foreach (range(0, 4) as $tick)
                                            <span>{{ number_format($chartMax * $tick / 4) }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <dl class="analytics-pie-legend mt-3 mb-0">
                                <div>
                                    <dt>{{ __('Received') }}</dt>
                                    <dd>{{ number_format($metrics['incoming']) }}</dd>
                                </div>
                                <div>
                                    <dt>{{ __('Resolved · FIR submitted') }}</dt>
                                    <dd>{{ number_format($metrics['resolved']) }}</dd>
                                </div>
                            </dl>
                            @if ($metrics['incoming'] === 0 && $metrics['resolved'] === 0)
                                <h3 class="h6 mt-3">{{ __('No cases to chart for this period') }}</h3>
                                <p class="mb-0">{{ __('No received or resolved cases in this period. Backlog may still remain.') }}</p>
                            @endif
                            <figcaption id="flow-chart-note" class="text-muted mt-3">
                                {{ __('Backlog is shown separately above.') }}
                            </figcaption>
                        </div>
                    </figure>
                </div>
                <div class="col-lg-4">
                    @php
                        $outcomeTotal = $metrics['resolved'] + $metrics['pending'];
                        $resolvedShare = $outcomeTotal > 0 ? $metrics['resolved'] / $outcomeTotal * 100 : 0;
                    @endphp
                    <figure class="card h-100 mb-0" aria-labelledby="outcome-title" aria-describedby="outcome-note">
                        <div class="card-body">
                            <h2 id="outcome-title">{{ __('Resolution and backlog') }}</h2>
                            @if ($outcomeTotal > 0)
                                @php
                                    $outcomePayload = [
                                        'labels' => [__('Resolved during period'), __('Pending at period end')],
                                        'values' => [$metrics['resolved'], $metrics['pending']],
                                    ];
                                @endphp
                                <div data-ct-chart="outcome" data-chart-payload='@json($outcomePayload)'>
                                    <div class="ct-chart-stage ct-chart-stage--doughnut" aria-hidden="true">
                                        <canvas></canvas>
                                    </div>
                                    <svg class="analytics-pie ct-chart-fallback" viewBox="0 0 80 80" aria-hidden="true" focusable="false">
                                        <circle cx="40" cy="40" r="32" class="analytics-pie__pending"/>
                                        <circle cx="40" cy="40" r="16" fill="none" stroke-width="32"
                                                pathLength="100" stroke-dasharray="{{ $resolvedShare }} {{ 100 - $resolvedShare }}"
                                                transform="rotate(-90 40 40)" class="analytics-pie__resolved"/>
                                    </svg>
                                </div>
                                <dl class="analytics-pie-legend">
                                    <div>
                                        <dt><span class="analytics-swatch analytics-swatch--resolved" aria-hidden="true"></span>{{ __('Resolved during period') }}</dt>
                                        <dd>{{ number_format($metrics['resolved']) }} <span class="text-muted">({{ number_format($resolvedShare, 1) }}%)</span></dd>
                                    </div>
                                    <div>
                                        <dt><span class="analytics-swatch analytics-swatch--pending" aria-hidden="true"></span>{{ __('Pending at period end') }}</dt>
                                        <dd>{{ number_format($metrics['pending']) }} <span class="text-muted">({{ number_format(100 - $resolvedShare, 1) }}%)</span></dd>
                                    </div>
                                </dl>
                            @else
                                <h3 class="h6">{{ __('No cases to chart for this period') }}</h3>
                                <p class="analytics-chart-empty">{{ __('No resolved or pending cases to chart for this period.') }}</p>
                            @endif
                            <figcaption id="outcome-note" class="text-muted small">
                                {{ __('Total: :total cases = :resolved resolved during period + :pending pending at period end.', ['total' => number_format($outcomeTotal), 'resolved' => number_format($metrics['resolved']), 'pending' => number_format($metrics['pending'])]) }}
                                {{ __('Cases resolved before the period are excluded. This is not the Clearance Rate.') }}
                            </figcaption>
                        </div>
                    </figure>
                </div>
            </div>

            @if ($metrics['untracked'] > 0 || $metrics['closed_without_date'] > 0)
            <div class="card">
                <div class="card-body">
                    <div class="subheader-stack mb-0">
                    @if ($metrics['untracked'] > 0)
                        <p class="text-muted small">
                            {{ trans_choice(
                                '{1} :n case has no timeline recorded and is not counted.|[2,*] :n cases have no timeline recorded and are not counted.',
                                $metrics['untracked'],
                                ['n' => $metrics['untracked']]
                            ) }}
                        </p>
                    @endif

                    @if ($metrics['closed_without_date'] > 0)
                        <p class="text-muted small">
                            {{ trans_choice(
                                '{1} :n closed case has no FIR date and cannot be placed in a resolution period.|[2,*] :n closed cases have no FIR date and cannot be placed in a resolution period.',
                                $metrics['closed_without_date'],
                                ['n' => $metrics['closed_without_date']]
                            ) }}
                        </p>
                    @endif
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

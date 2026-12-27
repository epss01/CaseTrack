@extends('layouts.app')

@section('title', __('Case profiles'))

@php
    $user = auth()->user();
    $officeWide = $user->isSupervisor();
    $hasCustomDates = $from !== $filterDefaults['from'] || $to !== $filterDefaults['to'];
    $hasCustomFilters = $hasCustomDates || $investigatorId !== null;
    $showInvestigatorColumn = $officeWide && $selectedInvestigator === null;
    $filterQueryBase = array_filter([
        'from' => $hasCustomDates ? $from : null,
        'to' => $hasCustomDates ? $to : null,
        'investigator_id' => $investigatorId,
    ], static fn ($value) => $value !== null);
    $activeQueryBase = $filterQueryBase + ($viewMode === 'complexity' ? ['view' => 'complexity'] : []);
    $clearFiltersUrl = route('reports.case-profiles', $viewMode === 'complexity' ? ['view' => 'complexity'] : []);
    $formatMedian = static fn (float $value): string => fmod($value, 1.0) === 0.0
        ? number_format($value, 0)
        : number_format($value, 1);
@endphp

@section('content')
<div class="container-fluid container-wide record-spacing">
    @include('reports.partials.navigation')
    <div class="page-heading">
        <div>
            <div class="d-flex align-items-center gap-1">
                <h1 class="mb-0">{{ __('Case profiles') }}</h1>
                @include('partials.info-toggle', ['helpId' => 'profiles-grouping-help', 'helpLabel' => __('How cases are grouped')])
            </div>
            <p class="text-muted mb-0 mt-1">
                {{ $officeWide ? __('Office-wide') : __('My cases') }}
                @if ($selectedInvestigator)
                    &middot; {{ $selectedInvestigator->full_name }}
                @endif
                &middot; {{ $user->office_region }}
                &middot; {{ __(':eligible of :submitted FIR submissions eligible', ['eligible' => number_format($report['eligible']), 'submitted' => number_format($report['submitted'])]) }}
            </p>
            <p class="text-muted small mb-0 mt-1">
                @php $provenance = $report['provenance']; @endphp
                @if ($report['eligible'] === 0)
                    {{ __('Grouped by FIR submission date.') }}
                @elseif ($provenance['current_fallback_count'] === 0)
                    {{ __('Grouped by FIR submission date using frozen FIR-time complexity and party snapshots.') }}
                @elseif ($provenance['snapshot_count'] > 0 && $provenance['current_fallback_count'] > 0)
                    {{ trans_choice(
                        '{1} :snap of :eligible eligible cases used FIR-time snapshots; 1 predated snapshot tracking and uses current records.|[2,*] :snap of :eligible eligible cases used FIR-time snapshots; :fallback predated snapshot tracking and use current records.',
                        $provenance['current_fallback_count'],
                        [
                            'snap' => number_format($provenance['snapshot_count']),
                            'eligible' => number_format($report['eligible']),
                            'fallback' => number_format($provenance['current_fallback_count']),
                        ]
                    ) }}
                @else
                    {{ __('Grouped by FIR submission date; complexity and party counts reflect current records.') }}
                @endif
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3">
            <p class="mb-0 text-muted">
                {{ $periodFrom->translatedFormat('d M Y') }} &ndash; {{ $periodTo->translatedFormat('d M Y') }}
                &middot; {{ trans_choice('{1} :n day|[2,*] :n days', $periodDays, ['n' => $periodDays]) }}
            </p>
            @include('reports.partials.filter-controls', ['panelId' => 'profile-filters', 'clearUrl' => $clearFiltersUrl, 'filters' => ['from' => $from, 'to' => $to, 'investigator_id' => $investigatorId], 'investigators' => $investigators])
        </div>
    </div>
    <div id="profiles-grouping-help" class="collapse">
        <div class="info-panel mb-4">
            <p class="mb-2">{{ __('K-means groups cases with similar complexity, party record counts and days from docket to FIR submission. Each measurement is standardized across the eligible cases so the three carry equal weight. A value shared by every case has no effect on grouping.') }}</p>
            <p class="mb-2">{{ __('The period uses the date of Final Investigation Report (FIR) submission, regardless of case status. Cases without a submission date cannot be placed in a period. Party records count each victim, respondent and complainant entry, including entries for the same person in different roles.') }}</p>
            <p class="mb-0">{{ __('When an FIR date is first recorded, CaseTrack freezes the case’s complexity and party counts as an FIR-time snapshot. Pre-existing FIR records without a snapshot fall back to current records. Imports that default a missing or invalid complexity to 3 are tracked until manually edited.') }}</p>
        </div>
    </div>
    <div id="profile-filters" class="collapse{{ $errors->any() ? ' show' : '' }}">
        <form data-submit-feedback method="GET" action="{{ route('reports.case-profiles') }}" class="card filter-panel mb-4">
            @if ($viewMode === 'complexity')
                <input type="hidden" name="view" value="complexity">
            @endif
            <fieldset class="card-body">
                <legend class="h6">{{ $officeWide ? __('Filter case profiles') : __('FIR submission period') }}</legend>
                <div class="filter-fields">
                    @foreach (['from' => [__('From'), $from], 'to' => [__('To'), $to]] as $field => [$label, $date])
                        <div class="filter-field">
                            <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                            <input type="date" name="{{ $field }}" id="{{ $field }}"
                                   class="form-control @error($field) is-invalid @enderror"
                                   value="{{ is_string(old($field)) ? old($field) : $date }}"
                                   @error($field) aria-invalid="true" aria-describedby="{{ $field }}-error" @enderror>
                            @error($field)
                                <span id="{{ $field }}-error" class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                    @endforeach
                    @if ($officeWide)
                        @php
                            $oldInput = session()->getOldInput();
                            $selectedInvestigatorValue = array_key_exists('investigator_id', $oldInput)
                                ? (is_scalar($oldInput['investigator_id']) ? (string) $oldInput['investigator_id'] : '')
                                : (string) ($investigatorId ?? '');
                        @endphp
                        <div class="filter-field">
                            <label class="form-label" for="investigator_id">{{ __('Investigator') }}</label>
                            <select class="form-select @error('investigator_id') is-invalid @enderror"
                                    id="investigator_id" name="investigator_id"
                                    @error('investigator_id') aria-invalid="true" aria-describedby="investigator_id-error" @enderror>
                                <option value="">{{ __('All investigators') }}</option>
                                @foreach ($investigators as $investigator)
                                    <option value="{{ $investigator->id }}"
                                        @selected($selectedInvestigatorValue === (string) $investigator->id)>
                                        {{ $investigator->full_name }}
                                    </option>
                                @endforeach
                            </select>
                            @error('investigator_id')
                                <span id="investigator_id-error" class="invalid-feedback" role="alert">{{ $message }}</span>
                            @enderror
                        </div>
                    @endif
                    <div class="filter-actions">
                        @if ($hasCustomFilters)
                            <a class="btn btn-outline-secondary" href="{{ $clearFiltersUrl }}">{{ __('Clear filters') }}</a>
                        @endif
                        <button class="btn btn-primary" type="submit">
                            @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                        </button>
                    </div>
                </div>
            </fieldset>
        </form>
    </div>
    @if ($errors->any())
        <div class="info-panel mb-4" role="note">
            <p class="mb-0">{{ __('The filter values above could not be applied. Results below still reflect :from – :to.', ['from' => $periodFrom->translatedFormat('d M Y'), 'to' => $periodTo->translatedFormat('d M Y')]) }}</p>
        </div>
    @endif
    @if ($provenance['import_default_count'] > 0)
        <div class="info-panel mb-4" role="note">
            <p class="mb-0">
                @if ($report['eligible'] === 1)
                    {{ __('1 of 1 eligible case still carries an unedited import-default complexity of 3.') }}
                @else
                    {{ trans_choice(
                        '{1} :count of :eligible eligible cases still carries an unedited import-default complexity of 3.|[2,*] :count of :eligible eligible cases still carry an unedited import-default complexity of 3.',
                        $provenance['import_default_count'],
                        ['count' => number_format($provenance['import_default_count']), 'eligible' => number_format($report['eligible'])]
                    ) }}
                @endif
            </p>
        </div>
    @endif
    <nav class="btn-group mb-4" aria-label="{{ __('Grouping view') }}">
        <a class="btn {{ $viewMode === 'profiles' ? 'btn-primary' : 'btn-outline-primary' }}"
           href="{{ route('reports.case-profiles', $filterQueryBase) }}"
           @if ($viewMode === 'profiles') aria-current="page" @endif>
            {{ __('Case profiles (K-means)') }}
        </a>
        <a class="btn {{ $viewMode === 'complexity' ? 'btn-primary' : 'btn-outline-primary' }}"
           href="{{ route('reports.case-profiles', $filterQueryBase + ['view' => 'complexity']) }}"
           @if ($viewMode === 'complexity') aria-current="page" @endif>
            {{ __('By complexity (1–5)') }}
        </a>
    </nav>
    @if ($viewMode === 'complexity')
        <section class="card mb-4" aria-labelledby="complexity-comparison-title">
            <div class="card-body">
                <h2 id="complexity-comparison-title">{{ __('By complexity (1–5)') }}</h2>
                @if ($report['complexity_groups'])
                    <p>{{ __('Eligible FIR submissions grouped directly by recorded complexity score (1–5) for this period. No clustering is applied in this view.') }}</p>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Complexity score comparison') }}">
                        <table class="table table-data table-data--metrics align-middle mb-0" aria-label="{{ __('FIR submission averages grouped by complexity score') }}">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Complexity (1–5)') }}</th>
                                    <th scope="col" class="text-end">{{ __('Cases') }}</th>
                                    <th scope="col" class="text-end">{{ __('Share of eligible cases') }}</th>
                                    <th scope="col" class="text-end">{{ __('Party records') }}</th>
                                    <th scope="col" class="text-end">{{ __('Days to FIR') }}</th>
                                    <th scope="col" class="text-end">{{ __('Over 120 days') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['complexity_groups'] as $group)
                                    @php $stats = $group['stats']; @endphp
                                    <tr>
                                        <th scope="row">{{ __('Complexity :w', ['w' => $group['weight']]) }}</th>
                                        <td class="text-end">{{ number_format(count($group['members'])) }}</td>
                                        <td class="text-end">{{ number_format(100 * count($group['members']) / $report['eligible'], 1) }}%</td>
                                        @foreach ([1, 2] as $axis)
                                            <td class="text-end text-nowrap">
                                                <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                                <span class="cell-sub text-muted">
                                                    {{ __('Med :med · :min–:max', [
                                                        'med' => $formatMedian($stats['medians'][$axis]),
                                                        'min' => number_format($stats['ranges'][$axis][0]),
                                                        'max' => number_format($stats['ranges'][$axis][1]),
                                                    ]) }}
                                                </span>
                                            </td>
                                        @endforeach
                                        <td class="text-end text-nowrap">
                                            {{ number_format($stats['over_120_count']) }}
                                            <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            @php $stats = $report['cohort_stats']; @endphp
                            <tfoot>
                                <tr>
                                    <th scope="row">{{ __('All eligible cases') }}</th>
                                    <td class="text-end">{{ number_format($report['eligible']) }}</td>
                                    <td class="text-end">100.0%</td>
                                    @foreach ([1, 2] as $axis)
                                        <td class="text-end text-nowrap">
                                            <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                            <span class="cell-sub text-muted">
                                                {{ __('Med :med · :min–:max', [
                                                    'med' => $formatMedian($stats['medians'][$axis]),
                                                    'min' => number_format($stats['ranges'][$axis][0]),
                                                    'max' => number_format($stats['ranges'][$axis][1]),
                                                ]) }}
                                            </span>
                                        </td>
                                    @endforeach
                                    <td class="text-end text-nowrap">
                                        {{ number_format($stats['over_120_count']) }}
                                        <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @else
                    <h3 class="h6">{{ __('No eligible cases') }}</h3>
                    <p>{{ __('No eligible FIR submissions were recorded in this period.') }}</p>
                    <a class="btn btn-outline-primary mb-3" href="#from">{{ __('Change period') }}</a>
                @endif
                @include('reports.partials.excluded-submissions')
            </div>
        </section>
        @if ($report['complexity_groups'])
            <section class="card mb-4" aria-labelledby="cases-by-complexity-title">
                <div class="card-body">
                    <h2 id="cases-by-complexity-title">{{ __('Cases by complexity') }}</h2>
                    <p class="text-muted small mb-3">{{ __('Ordered by longest days to FIR first within each complexity score.') }}</p>
                    @foreach ($report['complexity_groups'] as $group)
                        @php
                            $stats = $group['stats'];
                            $memberCount = count($group['members']);
                            $share = 100 * $memberCount / $report['eligible'];
                            $sectionKey = 'complexity-'.$group['weight'];
                            $anchorId = $sectionKey.'-cases';
                            $openByDefault = count($report['complexity_groups']) === 1 || $expandedSection === $sectionKey;
                        @endphp
                        <details class="profile-details" id="{{ $anchorId }}"{{ $openByDefault ? ' open' : '' }}>
                            <summary>
                                <span>{{ trans_choice('{1} Complexity :w · :count case (:share%)|[2,*] Complexity :w · :count cases (:share%)', $memberCount, ['w' => $group['weight'], 'count' => number_format($memberCount), 'share' => number_format($share, 1)]) }}</span>
                                <span class="profile-details__meta">
                                    {{ __('Avg :days d (med :med, :min–:max) · :parties parties', [
                                        'days' => number_format($stats['means'][2], 1),
                                        'med' => $formatMedian($stats['medians'][2]),
                                        'min' => number_format($stats['ranges'][2][0]),
                                        'max' => number_format($stats['ranges'][2][1]),
                                        'parties' => number_format($stats['means'][1], 1),
                                    ]) }}
                                </span>
                            </summary>
                            @include('reports.partials.profile-cases-table', [
                                'members' => $group['members'],
                                'sectionKey' => $sectionKey,
                                'anchorId' => $anchorId,
                                'activeQueryBase' => $activeQueryBase,
                                'showInvestigatorColumn' => $showInvestigatorColumn,
                                'regionLabel' => __('Complexity :w case details', ['w' => $group['weight']]),
                                'tableLabel' => __('Cases with complexity :w', ['w' => $group['weight']]),
                            ])
                        </details>
                    @endforeach
                </div>
            </section>
        @endif
    @else
    <section class="card mb-4" aria-labelledby="profile-comparison-title">
        <div class="card-body">
            <h2 id="profile-comparison-title">{{ __('Profile comparison') }}</h2>
            @if ($report['reason'])
                <h3 class="h6">{{ $report['eligible'] < 15 ? __('Not enough eligible cases') : ($report['reason'] === 'Fewer than three distinct combinations of recorded values are available.' ? __('Not enough variation for three profiles') : __('Profiles unavailable for this period')) }}</h3>
                <p>{{ __($report['reason']) }}</p>
                @if ($report['outlier_cases'])
                    @php
                        $outlierCount = count($report['outlier_cases']);
                        $outlierDays = array_map(static fn ($m) => $m['values'][2], $report['outlier_cases']);
                        $outlierMin = min($outlierDays);
                        $outlierMax = max($outlierDays);
                    @endphp
                    <p class="text-muted small">
                        @if ($outlierMin === $outlierMax)
                            {{ trans_choice('{1} Isolated case in the best unconstrained fit (:count case) was at :days days to FIR.|[2,*] Isolated cases in the best unconstrained fit (:count cases) were at :days days to FIR.', $outlierCount, ['count' => number_format($outlierCount), 'days' => number_format($outlierMin)]) }}
                        @else
                            {{ trans_choice('{1} Isolated case in the best unconstrained fit (:count case) spanned :min–:max days to FIR.|[2,*] Isolated cases in the best unconstrained fit (:count cases) spanned :min–:max days to FIR.', $outlierCount, ['count' => number_format($outlierCount), 'min' => number_format($outlierMin), 'max' => number_format($outlierMax)]) }}
                        @endif
                    </p>
                @endif
                <a class="btn btn-outline-primary mb-3" href="#from">{{ __('Change period') }}</a>
            @else
                <p>{{ __('Profiles are ordered by average days from docket to Final Investigation Report (FIR) submission. Profile numbers apply only to this selection.') }}</p>
            @endif
            @if ($report['constant_axes'])
                <div class="info-panel mb-3" role="note">
                    <p class="mb-0">
                        {{ __('Constant measurement in this period:') }}
                        {{ collect($report['constant_axes'])->map(fn ($axis) => __(':label is :value for every eligible case', ['label' => __($axis['label']), 'value' => number_format($axis['value'])]))->implode('; ') }}.
                        {{ __('Constant measurements have no effect on grouping.') }}
                    </p>
                </div>
            @endif
            @if ($report['profiles'])
                @php
                    $cohortDaysMean = $report['cohort_stats']['means'][2];
                    $durationRanks = [
                        0 => __('Shortest FIR duration'),
                        1 => __('Mid-range FIR duration'),
                        2 => __('Longest FIR duration'),
                    ];
                    $hasDistinctMeans = count(array_unique(array_map(
                        static fn ($p) => round($p['stats']['means'][2], 1),
                        $report['profiles']
                    ))) === count($report['profiles']);

                    $maxDays = max(array_map(static fn ($p) => $p['stats']['ranges'][2][1], $report['profiles']));
                    $statutoryDays = \App\Services\CaseDeadlineService::HUNDRED_TWENTIETH_DAY;
                    $showStatutoryMark = $maxDays >= 80;
                    $axisMax = $showStatutoryMark
                        ? max($statutoryDays + 10, (int) ceil($maxDays * 1.08))
                        : max(4, (int) ceil($maxDays * 1.12));

                    $rangePayload = [
                        'labels' => collect($report['profiles'])->values()->map(fn ($_, $idx) => __('Profile :n', ['n' => $idx + 1]))->all(),
                        'ranges' => collect($report['profiles'])->map(fn ($p) => $p['stats']['ranges'][2])->all(),
                        'medians' => collect($report['profiles'])->map(fn ($p) => round($p['stats']['medians'][2], 1))->all(),
                        'means' => collect($report['profiles'])->map(fn ($p) => round($p['stats']['means'][2], 1))->all(),
                        'counts' => collect($report['profiles'])->map(fn ($p) => count($p['members']))->all(),
                        'shares' => collect($report['profiles'])->map(fn ($p) => round(100 * count($p['members']) / $report['eligible'], 1))->all(),
                        'over120' => collect($report['profiles'])->map(fn ($p) => $p['stats']['over_120_count'])->all(),
                        'cohortMean' => round($cohortDaysMean, 1),
                        'statutoryMark' => $showStatutoryMark ? $statutoryDays : null,
                        'axisMax' => $axisMax,
                    ];
                @endphp

                <div class="row g-3 mb-4">
                    @foreach ($report['profiles'] as $profile)
                        @php
                            $stats = $profile['stats'];
                            $memberCount = count($profile['members']);
                            $share = 100 * $memberCount / $report['eligible'];
                            $delta = round($stats['means'][2] - $cohortDaysMean, 1);
                            $deltaLabel = abs($delta) < 0.05
                                ? __('Same as all eligible')
                                : ($delta > 0
                                    ? __('+:d d vs. all eligible', ['d' => number_format($delta, 1)])
                                    : __('−:d d vs. all eligible', ['d' => number_format(abs($delta), 1)]));
                        @endphp
                        <div class="col-md-4">
                            <div class="profile-overview-card">
                                <div class="profile-overview-card__head">
                                    <div class="min-w-0">
                                        <h3 class="h6 mb-0">{{ __('Profile :n', ['n' => $loop->iteration]) }}</h3>
                                        @if ($hasDistinctMeans)
                                            <p class="text-muted small mb-0">{{ $durationRanks[$loop->index] ?? '' }}</p>
                                        @endif
                                    </div>
                                    <span class="badge badge-soft-blue">
                                        {{ __(':count (:share%)', ['count' => number_format($memberCount), 'share' => number_format($share, 1)]) }}
                                    </span>
                                </div>
                                <div class="profile-overview-card__primary">
                                    <p class="profile-overview-card__value mb-0">
                                        {{ __(':days days', ['days' => number_format($stats['means'][2], 1)]) }}
                                    </p>
                                    <p class="text-muted small mb-0">
                                        {{ __('Mean to FIR · :delta', ['delta' => $deltaLabel]) }}
                                    </p>
                                    <p class="text-muted small mb-0">
                                        {{ __('Median :med d · Range :min–:max d', [
                                            'med' => $formatMedian($stats['medians'][2]),
                                            'min' => number_format($stats['ranges'][2][0]),
                                            'max' => number_format($stats['ranges'][2][1]),
                                        ]) }}
                                    </p>
                                </div>
                                <dl class="profile-overview-card__metrics mb-0">
                                    <div>
                                        <dt>{{ __('Complexity') }}</dt>
                                        <dd>{{ number_format($stats['means'][0], 1) }} / 5 <span class="text-muted">({{ __('med :m', ['m' => $formatMedian($stats['medians'][0])]) }})</span></dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Party records') }}</dt>
                                        <dd>{{ number_format($stats['means'][1], 1) }} <span class="text-muted">({{ __('med :m', ['m' => $formatMedian($stats['medians'][1])]) }})</span></dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Over 120 days') }}</dt>
                                        <dd class="{{ $stats['over_120_count'] > 0 ? 'profile-overview-card__alert' : '' }}">
                                            {{ number_format($stats['over_120_count']) }} ({{ number_format($stats['over_120_share'], 1) }}%)
                                        </dd>
                                    </div>
                                </dl>
                                <a class="profile-overview-card__jump"
                                   href="#profile-{{ $loop->iteration }}-cases"
                                   data-profile-jump="profile-{{ $loop->iteration }}-cases">
                                    {{ __('View :count cases', ['count' => number_format($memberCount)]) }}<span class="visually-hidden"> {{ __('in Profile :n', ['n' => $loop->iteration]) }}</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                <figure class="profile-range-figure mb-4" aria-labelledby="fir-range-chart-title" aria-describedby="fir-range-chart-note">
                    <div class="profile-range-figure__head">
                        <h3 id="fir-range-chart-title" class="h6 mb-0">{{ __('Days to FIR spread across profiles') }}</h3>
                        <ul class="profile-range-legend mb-0" aria-hidden="true">
                            <li><span class="profile-range-legend__bar"></span>{{ __('Min–max range') }}</li>
                            <li><span class="profile-range-legend__dot"></span>{{ __('Median') }}</li>
                            <li><span class="profile-range-legend__ref profile-range-legend__ref--avg"></span>{{ __('All eligible avg (:d d)', ['d' => number_format($cohortDaysMean, 1)]) }}</li>
                            @if ($showStatutoryMark)
                                <li><span class="profile-range-legend__ref profile-range-legend__ref--limit"></span>{{ __('120-day mark') }}</li>
                            @endif
                        </ul>
                    </div>
                    <div data-ct-chart="profile-range" data-chart-payload='@json($rangePayload)'>
                        <div class="ct-chart-stage ct-chart-stage--profile-range" aria-hidden="true">
                            <canvas></canvas>
                        </div>
                        <div class="ct-chart-fallback profile-range-fallback" aria-hidden="true">
                            @foreach ($report['profiles'] as $profile)
                                @php
                                    [$rMin, $rMax] = $profile['stats']['ranges'][2];
                                    $rMed = $profile['stats']['medians'][2];
                                    $leftPct = $axisMax > 0 ? ($rMin / $axisMax) * 100 : 0;
                                    $widthPct = $axisMax > 0 ? (($rMax - $rMin) / $axisMax) * 100 : 0;
                                    $medPct = $axisMax > 0 ? ($rMed / $axisMax) * 100 : 0;
                                @endphp
                                <div class="profile-range-fallback__row">
                                    <div class="d-flex flex-wrap justify-content-between gap-2 small mb-1">
                                        <strong>{{ __('Profile :n', ['n' => $loop->iteration]) }}</strong>
                                        <span class="text-muted">{{ __(':min–:max d (med :med d)', ['min' => number_format($rMin), 'max' => number_format($rMax), 'med' => $formatMedian($rMed)]) }}</span>
                                    </div>
                                    <div class="profile-range-fallback__track">
                                        <span class="profile-range-fallback__bar" style="left: {{ $leftPct }}%; width: {{ $widthPct }}%"></span>
                                        <span class="profile-range-fallback__ref profile-range-fallback__ref--avg" style="left: {{ min(100, ($cohortDaysMean / $axisMax) * 100) }}%"></span>
                                        @if ($showStatutoryMark)
                                            <span class="profile-range-fallback__ref profile-range-fallback__ref--limit" style="left: {{ min(100, ($statutoryDays / $axisMax) * 100) }}%"></span>
                                        @endif
                                        <span class="profile-range-fallback__dot" style="left: {{ $medPct }}%"></span>
                                    </div>
                                </div>
                            @endforeach
                            <div class="d-flex justify-content-between text-muted small mt-2">
                                <span>0 d</span>
                                <span>{{ number_format((int) round($axisMax / 2)) }} d</span>
                                <span>{{ number_format($axisMax) }} d</span>
                            </div>
                        </div>
                    </div>
                    <figcaption id="fir-range-chart-note" class="text-muted small mt-2">
                        {{ __('All three profiles share one zero-based calendar-day scale so spread and overlap stay visible.') }}
                        @if ($showStatutoryMark)
                            {{ __('Dashed lines mark the cohort average (:avg days) and the 120-day statutory FIR milestone.', ['avg' => number_format($cohortDaysMean, 1)]) }}
                        @else
                            {{ __('The dashed line marks the cohort average (:avg days).', ['avg' => number_format($cohortDaysMean, 1)]) }}
                            {{ trans_choice('{0} All eligible cases in this period finished within 0 days, below the 120-day statutory milestone.|{1} All eligible cases in this period finished within 1 day, below the 120-day statutory milestone.|[2,*] All eligible cases in this period finished within :max days, below the 120-day statutory milestone.', $maxDays, ['max' => number_format($maxDays)]) }}
                        @endif
                    </figcaption>
                </figure>
            @endif

            @if ($report['cohort_stats'] !== null)
                <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Case profile comparison') }}">
                    <table class="table table-data table-data--metrics align-middle mb-0" aria-label="{{ $report['profiles'] ? __('Profile averages compared with all eligible cases') : __('Summary of all eligible cases') }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Group') }}</th>
                                <th scope="col" class="text-end">{{ __('Cases') }}</th>
                                <th scope="col" class="text-end">{{ __('Share of eligible cases') }}</th>
                                <th scope="col" class="text-end">{{ __('Complexity (1–5)') }}</th>
                                <th scope="col" class="text-end">{{ __('Party records') }}</th>
                                <th scope="col" class="text-end">{{ __('Days to FIR') }}</th>
                                <th scope="col" class="text-end">{{ __('Over 120 days') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @if ($report['profiles'])
                                @foreach ($report['profiles'] as $profile)
                                    @php $stats = $profile['stats']; @endphp
                                    <tr>
                                        <th scope="row">{{ __('Profile :n', ['n' => $loop->iteration]) }}</th>
                                        <td class="text-end">{{ number_format(count($profile['members'])) }}</td>
                                        <td class="text-end">{{ number_format(100 * count($profile['members']) / $report['eligible'], 1) }}%</td>
                                        @for ($axis = 0; $axis < 3; $axis++)
                                            <td class="text-end text-nowrap">
                                                <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                                <span class="cell-sub text-muted">
                                                    {{ __('Med :med · :min–:max', [
                                                        'med' => $formatMedian($stats['medians'][$axis]),
                                                        'min' => number_format($stats['ranges'][$axis][0]),
                                                        'max' => number_format($stats['ranges'][$axis][1]),
                                                    ]) }}
                                                </span>
                                            </td>
                                        @endfor
                                        <td class="text-end text-nowrap">
                                            {{ number_format($stats['over_120_count']) }}
                                            <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                        </td>
                                    </tr>
                                @endforeach
                            @else
                                @php $stats = $report['cohort_stats']; @endphp
                                <tr>
                                    <th scope="row">{{ __('All eligible cases') }}</th>
                                    <td class="text-end">{{ number_format($report['eligible']) }}</td>
                                    <td class="text-end">100.0%</td>
                                    @for ($axis = 0; $axis < 3; $axis++)
                                        <td class="text-end text-nowrap">
                                            <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                            <span class="cell-sub text-muted">
                                                {{ __('Med :med · :min–:max', [
                                                    'med' => $formatMedian($stats['medians'][$axis]),
                                                    'min' => number_format($stats['ranges'][$axis][0]),
                                                    'max' => number_format($stats['ranges'][$axis][1]),
                                                ]) }}
                                            </span>
                                        </td>
                                    @endfor
                                    <td class="text-end text-nowrap">
                                        {{ number_format($stats['over_120_count']) }}
                                        <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                        @if ($report['profiles'])
                            @php $stats = $report['cohort_stats']; @endphp
                            <tfoot>
                                <tr>
                                    <th scope="row">{{ __('All eligible cases') }}</th>
                                    <td class="text-end">{{ number_format($report['eligible']) }}</td>
                                    <td class="text-end">100.0%</td>
                                    @for ($axis = 0; $axis < 3; $axis++)
                                        <td class="text-end text-nowrap">
                                            <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                            <span class="cell-sub text-muted">
                                                {{ __('Med :med · :min–:max', [
                                                    'med' => $formatMedian($stats['medians'][$axis]),
                                                    'min' => number_format($stats['ranges'][$axis][0]),
                                                    'max' => number_format($stats['ranges'][$axis][1]),
                                                ]) }}
                                            </span>
                                        </td>
                                    @endfor
                                    <td class="text-end text-nowrap">
                                        {{ number_format($stats['over_120_count']) }}
                                        <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                    </td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>
            @endif
            @include('reports.partials.excluded-submissions')
        </div>
    </section>
    @if ($officeWide && $selectedInvestigator === null && $report['profiles'] && $report['investigator_breakdown'])
        <section class="card mb-4" aria-labelledby="investigator-breakdown-title">
            <div class="card-body">
                <h2 id="investigator-breakdown-title">{{ __('Cases by investigator across profiles') }}</h2>
                <p class="text-muted small mb-3">
                    {{ __('Descriptive count of how each investigator’s eligible FIR submissions landed across the office-wide profiles above. Investigator identity is never used to compute clusters.') }}
                </p>
                <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Investigator breakdown across profiles') }}">
                    <table class="table table-data align-middle mb-0" aria-label="{{ __('Eligible FIR submissions per investigator across profiles') }}">
                        <thead>
                            <tr>
                                <th scope="col">{{ __('Investigator') }}</th>
                                <th scope="col" class="text-end">{{ __('Eligible FIRs') }}</th>
                                <th scope="col" class="text-end">{{ __('Profile 1') }}</th>
                                <th scope="col" class="text-end">{{ __('Profile 2') }}</th>
                                <th scope="col" class="text-end">{{ __('Profile 3') }}</th>
                                <th scope="col" class="text-end">{{ __('Over 120 days') }}</th>
                                <th scope="col" class="text-end">{{ __('Action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($report['investigator_breakdown'] as $row)
                                @php $investigatorLabel = $row['name'] ?? __('Unassigned'); @endphp
                                <tr>
                                    <th scope="row">{{ $investigatorLabel }}</th>
                                    <td class="text-end">{{ number_format($row['total']) }}</td>
                                    <td class="text-end">{{ number_format($row['counts'][0]) }}</td>
                                    <td class="text-end">{{ number_format($row['counts'][1]) }}</td>
                                    <td class="text-end">{{ number_format($row['counts'][2]) }}</td>
                                    <td class="text-end">{{ number_format($row['over_120_count']) }}</td>
                                    <td class="text-end">
                                        @if ($row['id'] !== null)
                                            <a class="btn btn-sm btn-outline-secondary"
                                               href="{{ route('reports.case-profiles', $activeQueryBase + ['investigator_id' => $row['id']]) }}">
                                                {{ __('Filter') }}<span class="visually-hidden"> {{ __('by') }} {{ $investigatorLabel }}</span>
                                            </a>
                                        @else
                                            <span class="text-muted" aria-hidden="true">—</span>
                                            <span class="visually-hidden">{{ __('Not available') }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
    @if ($report['profiles'])
        <section class="card mb-4" aria-labelledby="cases-by-profile-title">
            <div class="card-body">
                <h2 id="cases-by-profile-title">{{ __('Cases by profile') }}</h2>
                <p class="text-muted small mb-3">{{ __('Ordered by longest days to FIR first within each profile.') }}</p>
                @foreach ($report['profiles'] as $profile)
                    @php
                        $stats = $profile['stats'];
                        $memberCount = count($profile['members']);
                        $share = 100 * $memberCount / $report['eligible'];
                        $sectionKey = (string) $loop->iteration;
                        $anchorId = 'profile-'.$loop->iteration.'-cases';
                    @endphp
                    <details class="profile-details" id="{{ $anchorId }}"{{ $expandedSection === $sectionKey ? ' open' : '' }}>
                        <summary>
                            <span>{{ __('Profile :n · :count cases (:share%)', ['n' => $loop->iteration, 'count' => number_format($memberCount), 'share' => number_format($share, 1)]) }}</span>
                            <span class="profile-details__meta">
                                {{ __('Avg :days d (med :med, :min–:max) · Complexity :comp · :parties parties', [
                                    'days' => number_format($stats['means'][2], 1),
                                    'med' => $formatMedian($stats['medians'][2]),
                                    'min' => number_format($stats['ranges'][2][0]),
                                    'max' => number_format($stats['ranges'][2][1]),
                                    'comp' => number_format($stats['means'][0], 1),
                                    'parties' => number_format($stats['means'][1], 1),
                                ]) }}
                            </span>
                        </summary>
                        @include('reports.partials.profile-cases-table', [
                            'members' => $profile['members'],
                            'sectionKey' => $sectionKey,
                            'anchorId' => $anchorId,
                            'activeQueryBase' => $activeQueryBase,
                            'showInvestigatorColumn' => $showInvestigatorColumn,
                            'regionLabel' => __('Profile :n case details', ['n' => $loop->iteration]),
                            'tableLabel' => __('Cases in profile :n', ['n' => $loop->iteration]),
                        ])
                    </details>
                @endforeach
            </div>
        </section>
    @elseif ($report['eligible'] > 0)
        <section class="card mb-4" id="eligible-cases" aria-labelledby="eligible-cases-title">
            <div class="card-body">
                <h2 id="eligible-cases-title">{{ __('Eligible FIR submissions') }}</h2>
                <p class="text-muted small mb-3">
                    {{ __('K-means profiles are unavailable for this selection. Showing the automatic fallback grouped by recorded complexity (1–5), ordered by longest days to FIR first.') }}
                </p>
                @if (count($report['complexity_groups']) > 1)
                    <div class="table-responsive mb-3" tabindex="0" role="region" aria-label="{{ __('Fallback breakdown by complexity') }}">
                        <table class="table table-data table-data--metrics align-middle mb-0" aria-label="{{ __('Eligible cases grouped by complexity score') }}">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Complexity (1–5)') }}</th>
                                    <th scope="col" class="text-end">{{ __('Cases') }}</th>
                                    <th scope="col" class="text-end">{{ __('Share of eligible cases') }}</th>
                                    <th scope="col" class="text-end">{{ __('Party records') }}</th>
                                    <th scope="col" class="text-end">{{ __('Days to FIR') }}</th>
                                    <th scope="col" class="text-end">{{ __('Over 120 days') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['complexity_groups'] as $group)
                                    @php $stats = $group['stats']; @endphp
                                    <tr>
                                        <th scope="row">{{ __('Complexity :w', ['w' => $group['weight']]) }}</th>
                                        <td class="text-end">{{ number_format(count($group['members'])) }}</td>
                                        <td class="text-end">{{ number_format(100 * count($group['members']) / $report['eligible'], 1) }}%</td>
                                        @foreach ([1, 2] as $axis)
                                            <td class="text-end text-nowrap">
                                                <span>{{ number_format($stats['means'][$axis], 1) }}</span>
                                                <span class="cell-sub text-muted">
                                                    {{ __('Med :med · :min–:max', [
                                                        'med' => $formatMedian($stats['medians'][$axis]),
                                                        'min' => number_format($stats['ranges'][$axis][0]),
                                                        'max' => number_format($stats['ranges'][$axis][1]),
                                                    ]) }}
                                                </span>
                                            </td>
                                        @endforeach
                                        <td class="text-end text-nowrap">
                                            {{ number_format($stats['over_120_count']) }}
                                            <span class="cell-sub text-muted">{{ number_format($stats['over_120_share'], 1) }}%</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @foreach ($report['complexity_groups'] as $group)
                    @php
                        $stats = $group['stats'];
                        $memberCount = count($group['members']);
                        $share = 100 * $memberCount / $report['eligible'];
                        $sectionKey = count($report['complexity_groups']) === 1 ? 'eligible' : 'complexity-'.$group['weight'];
                        $anchorId = count($report['complexity_groups']) === 1 ? 'eligible-cases' : $sectionKey.'-cases';
                        $openByDefault = count($report['complexity_groups']) === 1 || $expandedSection === $sectionKey || $expandedSection === 'eligible';
                    @endphp
                    <details class="profile-details" id="{{ $anchorId === 'eligible-cases' ? 'complexity-'.$group['weight'].'-cases' : $anchorId }}"{{ $openByDefault ? ' open' : '' }}>
                        <summary>
                            <span>{{ trans_choice('{1} Complexity :w · :count case (:share%)|[2,*] Complexity :w · :count cases (:share%)', $memberCount, ['w' => $group['weight'], 'count' => number_format($memberCount), 'share' => number_format($share, 1)]) }}</span>
                            <span class="profile-details__meta">
                                {{ __('Avg :days d (med :med, :min–:max) · :parties parties', [
                                    'days' => number_format($stats['means'][2], 1),
                                    'med' => $formatMedian($stats['medians'][2]),
                                    'min' => number_format($stats['ranges'][2][0]),
                                    'max' => number_format($stats['ranges'][2][1]),
                                    'parties' => number_format($stats['means'][1], 1),
                                ]) }}
                            </span>
                        </summary>
                        @include('reports.partials.profile-cases-table', [
                            'members' => $group['members'],
                            'sectionKey' => $sectionKey,
                            'anchorId' => $anchorId,
                            'activeQueryBase' => $activeQueryBase,
                            'showInvestigatorColumn' => $showInvestigatorColumn,
                            'regionLabel' => __('Complexity :w case details', ['w' => $group['weight']]),
                            'tableLabel' => __('Cases with complexity :w', ['w' => $group['weight']]),
                        ])
                    </details>
                @endforeach
            </div>
        </section>
    @endif
    @endif
</div>
@endsection

@extends('layouts.app')

@section('title', __('Case profiles'))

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
                {{ auth()->user()->isSupervisor() ? __('Office-wide') : __('My cases') }}
                &middot; {{ __(':eligible of :submitted FIR submissions eligible', ['eligible' => number_format($report['eligible']), 'submitted' => number_format($report['submitted'])]) }}
            </p>
        </div>
        @include('reports.partials.filter-controls', ['panelId' => 'profile-filters', 'clearUrl' => route('reports.case-profiles'), 'filters' => ['from' => $from, 'to' => $to], 'investigators' => collect()])
    </div>
    <div id="profiles-grouping-help" class="collapse">
        <div class="info-panel mb-4">
            <p class="mb-2">{{ __('K-means groups cases with similar complexity, party record counts and days from docket to FIR submission. Each measurement is standardized across the eligible cases so the three carry equal weight. A value shared by every case has no effect on grouping.') }}</p>
            <p class="mb-2">{{ __('The period uses the date of Final Investigation Report (FIR) submission, regardless of case status. Cases without a submission date cannot be placed in a period. Party records count each victim, respondent and complainant entry, including entries for the same person in different roles.') }}</p>
            <p class="mb-0">{{ __('Complexity and party counts reflect current records. Imports can substitute a default complexity when a source value is missing or invalid. The stored weight alone cannot identify which cases received that default.') }}</p>
        </div>
    </div>
    <div id="profile-filters" class="collapse @if ($errors->any()) show @endif">
    <form data-submit-feedback method="GET" action="{{ route('reports.case-profiles') }}" class="card filter-panel mb-4">
        <fieldset class="card-body">
            <legend class="h6">{{ __('FIR submission period') }}</legend>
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
                <div class="filter-actions">
                    <a class="btn btn-outline-secondary" href="{{ route('reports.case-profiles') }}">{{ __('Clear filters') }}</a>
                    <button class="btn btn-primary" type="submit">
                        @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                    </button>
                </div>
            </div>
        </fieldset>
    </form>
    </div>
    <section class="card mb-4">
        <div class="card-body">
            <h2>{{ __('Profile comparison') }}</h2>
            @if ($report['reason'])
                <h3 class="h6">{{ $report['eligible'] < 15 ? __('Not enough eligible cases') : ($report['reason'] === 'Fewer than three distinct combinations of recorded values are available.' ? __('Not enough variation for three profiles') : __('Profiles unavailable for this period')) }}</h3>
                <p>{{ __($report['reason']) }}</p>
                <a href="#from">{{ __('Change period') }}</a>
            @else
                <p>{{ __('Profiles are ordered by average days from docket to Final Investigation Report (FIR) submission. Profile numbers apply only to this selection.') }}</p>
            @endif
            @if ($report['profiles'])
                @php
                    $profileLabels = collect($report['profiles'])->values()->map(fn ($_, $idx) => __('Profile :n', ['n' => $idx + 1]))->push(__('All eligible'))->all();
                    $profileCharts = [
                        [
                            'title' => __('Mean complexity (1–5)'),
                            'values' => collect($report['profiles'])->map(fn ($p) => round($p['means'][0], 1))->push(round($report['cohort'][0], 1))->all(),
                            'suggestedMax' => 5,
                        ],
                        [
                            'title' => __('Mean party records'),
                            'values' => collect($report['profiles'])->map(fn ($p) => round($p['means'][1], 1))->push(round($report['cohort'][1], 1))->all(),
                            'suggestedMax' => null,
                        ],
                        [
                            'title' => __('Mean days to FIR'),
                            'values' => collect($report['profiles'])->map(fn ($p) => round($p['means'][2], 1))->push(round($report['cohort'][2], 1))->all(),
                            'suggestedMax' => null,
                        ],
                    ];
                @endphp
                <div class="row g-3 mb-4 ct-profile-charts" aria-hidden="true">
                    @foreach ($profileCharts as $chart)
                        <div class="col-lg-4">
                            <div class="ct-profile-chart-card" data-ct-chart="profile-metric" data-chart-payload='@json(['labels' => $profileLabels, 'values' => $chart['values'], 'suggestedMax' => $chart['suggestedMax']])'>
                                <h3 class="h6 mb-2">{{ $chart['title'] }}</h3>
                                <div class="ct-chart-stage ct-chart-stage--profile">
                                    <canvas></canvas>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($report['cohort'] !== null)
                <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Case profile comparison') }}">
                    <table class="table table-data align-middle mb-0" aria-label="{{ __('Profile averages compared with all eligible cases') }}">
                        <thead><tr>
                            @foreach ([__('Group'), __('Cases'), __('Share of eligible cases'), __('Mean complexity (1–5)'), __('Mean party records'), __('Mean days to FIR')] as $label)
                                <th scope="col">{{ $label }}</th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($report['profiles'] as $profile)
                                <tr>
                                    <th scope="row">{{ __('Profile :n', ['n' => $loop->iteration]) }}</th>
                                    <td>{{ number_format(count($profile['members'])) }}</td>
                                    <td>{{ number_format(100 * count($profile['members']) / $report['eligible'], 1) }}%</td>
                                    @foreach ($profile['means'] as $mean)
                                        <td>{{ number_format($mean, 1) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr>
                            <th scope="row">{{ __('All eligible cases') }}</th>
                            <td>{{ number_format($report['eligible']) }}</td>
                            <td>100%</td>
                            @foreach ($report['cohort'] as $mean)
                                <td>{{ number_format($mean, 1) }}</td>
                            @endforeach
                        </tr></tfoot>
                    </table>
                </div>
            @endif
            @if ($report['submitted'] > $report['eligible'])
                <h3 class="h6 mt-3">{{ __('Excluded submissions') }}</h3>
                <ul class="mb-0">
                    @foreach ($report['excluded'] as $reason => $count)
                        @if ($count)
                            <li>{{ __($reason) }} ({{ number_format($count) }})</li>
                        @endif
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
    @if ($report['profiles'])
        <section class="card mb-4">
            <div class="card-body">
                <h2>{{ __('Cases by profile') }}</h2>
                @foreach ($report['profiles'] as $profile)
                    <details class="calculation-details py-2">
                        <summary>{{ __('Profile :n · :count cases', ['n' => $loop->iteration, 'count' => number_format(count($profile['members']))]) }}</summary>
                        <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Profile :n case details', ['n' => $loop->iteration]) }}">
                            <table class="table table-data align-middle mb-0" aria-label="{{ __('Cases in profile :n', ['n' => $loop->iteration]) }}">
                                <thead><tr>
                                    <th scope="col">{{ __('Docket number') }}</th>
                                    <th scope="col">{{ __('Complexity (1–5)') }}</th>
                                    <th scope="col">{{ __('Party records') }}</th>
                                    <th scope="col">{{ __('Days to FIR') }}</th>
                                </tr></thead>
                                <tbody>
                                    @foreach ($profile['members'] as $member)
                                        <tr>
                                            <th scope="row"><a href="{{ route('reports.show', $member['id']) }}">{{ $member['docket'] }}</a></th>
                                            @foreach ($member['values'] as $value)
                                                <td>{{ number_format($value) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif
</div>
@endsection

{{-- Props: $metrics, $periodFrom, $periodTo, $officeWide --}}
@php
    $chartMax = max(4, (int) ceil(max($metrics['incoming'], $metrics['resolved']) / 4) * 4);
    $flowPayload = [
        'labels' => [__('Received'), __('Resolved · FIR submitted')],
        'values' => [$metrics['incoming'], $metrics['resolved']],
        'suggestedMax' => $chartMax,
    ];
@endphp

<section class="card h-100" aria-labelledby="dashboard-analytics-heading">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="mb-0" id="dashboard-analytics-heading">{{ __('Year-to-date analytics') }}</h2>
            <p class="text-muted small mb-0">
                {{ $periodFrom->translatedFormat('d M Y') }} &ndash; {{ $periodTo->translatedFormat('d M Y') }}
                &middot; {{ $officeWide ? __('Office-wide') : __('My cases') }}
            </p>
        </div>
        <a href="{{ route('reports.analytics') }}" class="btn btn-sm btn-outline-primary">{{ __('Full analytics') }}</a>
    </div>

    <div class="card-body d-flex flex-column">
        <div class="dashboard-analytics-metrics mb-3">
            <div class="dashboard-analytics-metric dashboard-analytics-metric--lead">
                <span class="dashboard-analytics-metric__label">{{ __('Clearance Rate') }}</span>
                <span class="dashboard-analytics-metric__value">
                    {{ $metrics['clearance_rate'] === null ? __('Not available') : number_format($metrics['clearance_rate'], 1).'%' }}
                </span>
                <span class="dashboard-analytics-metric__note">
                    {{ $metrics['clearance_rate'] === null
                        ? __('No cases received in this period.')
                        : __('Resolved ÷ received × 100. May exceed 100%.') }}
                </span>
            </div>

            <div class="dashboard-analytics-metric">
                <span class="dashboard-analytics-metric__label">{{ __('Disposition Time') }}</span>
                <span class="dashboard-analytics-metric__value">
                    {{ $metrics['disposition_days'] === null ? __('Not available') : __(':n days', ['n' => number_format($metrics['disposition_days'], 1)]) }}
                </span>
                <span class="dashboard-analytics-metric__note">
                    {{ $metrics['disposition_days'] === null
                        ? __('No cases resolved in this period.')
                        : __('Backlog in days at this period’s resolution rate. Not a completion forecast.') }}
                </span>
            </div>

            <div class="dashboard-analytics-metric">
                <span class="dashboard-analytics-metric__label">{{ __('Backlog at period end') }}</span>
                <span class="dashboard-analytics-metric__value">{{ number_format($metrics['pending']) }}</span>
                <span class="dashboard-analytics-metric__note">{{ __('Cases pending as of today.') }}</span>
            </div>
        </div>

        <figure class="mb-0 mt-auto" aria-labelledby="dashboard-flow-title" aria-describedby="dashboard-flow-note">
            <h3 class="h6 mb-2" id="dashboard-flow-title">{{ __('Received versus resolved') }}</h3>

            <div data-ct-chart="flow" data-chart-payload='@json($flowPayload)'>
                <div class="ct-chart-stage ct-chart-stage--flow-compact" aria-hidden="true">
                    <canvas></canvas>
                </div>
                <div class="ct-chart-fallback">
                    @foreach ([__('Received') => 'incoming', __('Resolved · FIR submitted') => 'resolved'] as $label => $key)
                        <div class="mb-2">
                            <div class="d-flex justify-content-between gap-3 mb-1 small">
                                <span>{{ $label }}</span>
                                <strong>{{ number_format($metrics[$key]) }}</strong>
                            </div>
                            <div class="analytics-bar-track" aria-hidden="true">
                                <div class="analytics-bar {{ $key === 'resolved' ? 'analytics-bar--resolved' : '' }}" style="width: {{ $metrics[$key] / $chartMax * 100 }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <dl class="analytics-pie-legend mt-2 mb-0">
                <div>
                    <dt>{{ __('Received (docketed)') }}</dt>
                    <dd>{{ number_format($metrics['incoming']) }}</dd>
                </div>
                <div>
                    <dt>{{ __('Resolved (FIR submitted)') }}</dt>
                    <dd>{{ number_format($metrics['resolved']) }}</dd>
                </div>
            </dl>

            @if ($metrics['incoming'] === 0 && $metrics['resolved'] === 0)
                <p class="text-muted small mt-2 mb-0">
                    {{ __('No received or resolved cases in this period. Backlog may still remain.') }}
                </p>
            @endif

            <figcaption id="dashboard-flow-note" class="text-muted small mt-2">
                {{ __('Backlog is counted separately above. Open Full analytics to filter by custom period or status.') }}
            </figcaption>
        </figure>

        @if ($metrics['untracked'] > 0 || $metrics['closed_without_date'] > 0)
            <div class="subheader-stack mt-3 mb-0 pt-2 border-top">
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
        @endif
    </div>
</section>

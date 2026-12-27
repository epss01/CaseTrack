@if ($report['submitted'] > $report['eligible'])
    <h3 class="h6 mt-3">{{ __('Excluded submissions') }}</h3>
    <ul class="mb-0">
        @foreach ($report['excluded'] as $reason => $count)
            @if ($count)
                <li>{{ __($reason) }} ({{ number_format($count) }})</li>
            @endif
        @endforeach
    </ul>
    @if ($report['excluded_cases'])
        @php
            $excludedLimit = 20;
            $excludedTotal = count($report['excluded_cases']);
            $showAllExcluded = $expandedSection === 'excluded';
            $visibleExcluded = $showAllExcluded ? $report['excluded_cases'] : array_slice($report['excluded_cases'], 0, $excludedLimit);
        @endphp
        <details class="profile-details mt-3" id="excluded-submissions"{{ $showAllExcluded ? ' open' : '' }}>
            <summary>
                <span>{{ __('Inspect excluded submissions (:count)', ['count' => number_format($excludedTotal)]) }}</span>
            </summary>
            <div class="table-responsive profile-table-scroll" tabindex="0" role="region" aria-label="{{ __('Excluded FIR submissions') }}">
                <table class="table table-data align-middle mb-0" aria-label="{{ __('Excluded FIR submissions') }}">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Docket number') }}</th>
                            <th scope="col">{{ __('Reason') }}</th>
                            <th scope="col" class="text-end">{{ __('Action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($visibleExcluded as $excludedCase)
                            <tr>
                                <th scope="row" class="profile-docket-cell">
                                    <a class="profile-docket-link" href="{{ route('reports.show', $excludedCase['id']) }}">{{ $excludedCase['docket'] }}</a>
                                    @if ($excludedCase['title'])
                                        <span class="cell-sub text-muted fw-normal">{{ $excludedCase['title'] }}</span>
                                    @endif
                                </th>
                                <td>{{ __($excludedCase['reason']) }}</td>
                                <td class="text-end">
                                    <a href="{{ route('cases.show', $excludedCase['id']) }}"
                                       class="btn btn-sm btn-outline-primary"
                                       data-case-drawer
                                       data-drawer-tab="timeline"
                                       data-drawer-docket="{{ $excludedCase['docket'] }}"
                                       data-drawer-title="{{ $excludedCase['title'] ?? $excludedCase['docket'] }}">
                                        {{ __('Inspect') }}<span class="visually-hidden"> {{ __('case') }} {{ $excludedCase['docket'] }}</span>
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if (! $showAllExcluded && $excludedTotal > $excludedLimit)
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
                    <p class="text-muted small mb-0">
                        {{ __('Showing the first :limit of :total excluded submissions.', ['limit' => number_format($excludedLimit), 'total' => number_format($excludedTotal)]) }}
                    </p>
                    <a class="btn btn-outline-secondary"
                       href="{{ route('reports.case-profiles', $activeQueryBase + ['expand' => 'excluded']) }}#excluded-submissions">
                        {{ __('Show all :total excluded', ['total' => number_format($excludedTotal)]) }}
                    </a>
                </div>
            @endif
        </details>
    @endif
@endif

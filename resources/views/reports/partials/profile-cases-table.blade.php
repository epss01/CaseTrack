@php
    $limit = 50;
    $total = count($members);
    $showAll = ($expandedSection ?? null) === $sectionKey;
    $visibleMembers = $showAll ? $members : array_slice($members, 0, $limit);
    $expandQuery = $activeQueryBase + ['expand' => $sectionKey];
@endphp
<div class="table-responsive profile-table-scroll" tabindex="0" role="region" aria-label="{{ $regionLabel }}">
    <table class="table table-data align-middle mb-0" aria-label="{{ $tableLabel }}">
        <thead>
            <tr>
                <th scope="col">{{ __('Docket number') }}</th>
                <th scope="col">{{ __('Status') }}</th>
                @if ($showInvestigatorColumn)
                    <th scope="col">{{ __('Investigator') }}</th>
                @endif
                <th scope="col">{{ __('Timeline') }}</th>
                <th scope="col" class="text-end">{{ __('Complexity (1–5)') }}</th>
                <th scope="col" class="text-end">{{ __('Party records') }}</th>
                <th scope="col" class="text-end">{{ __('Days to FIR') }}</th>
                <th scope="col" class="text-end">{{ __('Action') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($visibleMembers as $member)
                <tr>
                    <th scope="row" class="profile-docket-cell">
                        <a class="profile-docket-link" href="{{ route('reports.show', $member['id']) }}">{{ $member['docket'] }}</a>
                        @if ($member['title'])
                            <span class="cell-sub text-muted fw-normal">{{ $member['title'] }}</span>
                        @endif
                    </th>
                    <td>{{ $member['status'] ?? '—' }}</td>
                    @if ($showInvestigatorColumn)
                        <td>{{ $member['investigator'] ?? '—' }}</td>
                    @endif
                    <td class="text-nowrap">
                        <span>{{ __('Docket:') }} {{ $member['docket_date'] ?? '—' }}</span>
                        <span class="cell-sub text-muted">{{ __('FIR:') }} {{ $member['fir_date'] ?? '—' }}</span>
                        @if ($member['is_torture'] === true)
                            <span class="badge badge-soft-amber mt-1">{{ __('Torture case') }}</span>
                        @elseif ($member['is_torture'] === null)
                            <span class="cell-sub text-muted">{{ __('Torture: Unknown') }}</span>
                        @endif
                    </td>
                    <td class="text-end">{{ number_format($member['values'][0]) }}</td>
                    <td class="text-end text-nowrap">
                        <span>{{ number_format($member['values'][1]) }}</span>
                        <span class="cell-sub text-muted" aria-hidden="true">
                            {{ __('V::v · R::r · C::c', [
                                'v' => number_format($member['parties']['victims']),
                                'r' => number_format($member['parties']['respondents']),
                                'c' => number_format($member['parties']['complainants']),
                            ]) }}
                        </span>
                        <span class="visually-hidden">
                            {{ __('(:v victims, :r respondents, :c complainants)', [
                                'v' => number_format($member['parties']['victims']),
                                'r' => number_format($member['parties']['respondents']),
                                'c' => number_format($member['parties']['complainants']),
                            ]) }}
                        </span>
                    </td>
                    <td class="text-end text-nowrap">
                        <span>{{ number_format($member['values'][2]) }}</span>
                        @if ($member['values'][2] > \App\Services\CaseDeadlineService::HUNDRED_TWENTIETH_DAY)
                            <span class="badge badge-soft-red ms-1">
                                <span aria-hidden="true">&gt;120d</span>
                                <span class="visually-hidden">{{ __('Over 120 days') }}</span>
                            </span>
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('cases.show', $member['id']) }}"
                           class="btn btn-sm btn-outline-primary"
                           data-case-drawer
                           data-drawer-docket="{{ $member['docket'] }}"
                           data-drawer-title="{{ $member['title'] ?? $member['docket'] }}">
                            {{ __('Inspect') }}<span class="visually-hidden"> {{ __('case') }} {{ $member['docket'] }}</span>
                        </a>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if (! $showAll && $total > $limit)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 pt-2 border-top">
        <p class="text-muted small mb-0">
            {{ __('Showing the :limit longest-duration cases of :total.', ['limit' => number_format($limit), 'total' => number_format($total)]) }}
        </p>
        <a class="btn btn-outline-secondary"
           href="{{ route('reports.case-profiles', $expandQuery) }}#{{ $anchorId }}">
            {{ __('Show all :total cases', ['total' => number_format($total)]) }}
        </a>
    </div>
@endif

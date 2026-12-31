<div data-worksheet-view>
    <div data-worksheet-zoom hidden>
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <h3 class="h6 mb-0">{{ __('Worksheet view') }}</h3>
            <div class="d-flex flex-wrap align-items-center gap-2" role="group" aria-label="{{ __('Worksheet zoom controls') }}">
                <button type="button" class="btn btn-outline-primary icon-control" data-zoom-out data-ui-tooltip
                        data-bs-fallback-placements='["top","bottom"]'
                        aria-label="{{ __('Zoom out worksheet') }}" title="{{ __('Zoom out worksheet') }}">
                    @include('partials.icon', ['name' => 'minus'])
                </button>
                <output aria-live="polite" aria-atomic="true" aria-label="{{ __('Worksheet zoom') }}" data-zoom-value>100%</output>
                <button type="button" class="btn btn-outline-primary icon-control" data-zoom-in data-ui-tooltip
                        data-bs-fallback-placements='["top","bottom"]'
                        aria-label="{{ __('Zoom in worksheet') }}" title="{{ __('Zoom in worksheet') }}">
                    @include('partials.icon', ['name' => 'plus'])
                </button>
                <button type="button" class="btn btn-outline-primary" data-zoom-reset>{{ __('Reset') }}</button>
            </div>
        </div>
    </div>
<div class="table-responsive worksheet-scroll" tabindex="0" role="region" aria-label="{{ __('CHR monitoring records; scroll horizontally for all columns') }}">
    <table class="table table-bordered table-data chr-worksheet">
        <caption>{{ __('CHR monitoring fields, with CaseTrack status and year grouping for context. Scroll horizontally for people and timeline dates. Dashes mean no value is recorded.') }}</caption>
        <thead>
            <tr>
                <th rowspan="2" scope="col">{{ __('No.') }}</th>
                <th rowspan="2" scope="col">{{ __('Docket No.') }}</th>
                <th rowspan="2" scope="col">{{ __('Case title') }}</th>
                <th rowspan="2" scope="col">{{ __('Complainant') }}</th>
                <th colspan="4" scope="colgroup">{{ __('Victim/s') }}</th>
                <th colspan="4" scope="colgroup">{{ __('Respondent/s') }}</th>
                <th rowspan="2" scope="col">{{ __('Date/place of incident') }}</th>
                <th rowspan="2" scope="col">{{ __('Source of information') }}</th>
                <th colspan="5" scope="colgroup">{{ __('Timeline tracking') }}</th>
                <th colspan="2" scope="colgroup">{{ __('FIR submission') }}</th>
                <th rowspan="2" scope="col">{{ __('Submitted to') }}</th>
                <th rowspan="2" scope="col">{{ __('Case type') }}</th>
                <th rowspan="2" scope="col">{{ __('Specific action taken') }}</th>
                <th rowspan="2" scope="col">{{ __('Status') }}</th>
                <th rowspan="2" scope="col">{{ __('Year grouping') }}</th>
                @if ($officeWide)<th rowspan="2" scope="col">{{ __('Investigator') }}</th>@endif
            </tr>
            <tr>
                @foreach ([__('Name'), __('Age'), __('Status'), __('Sector'), __('Name'), __('Age'), __('Status'), __('Sector'), __('Date of docket'), __('Initial report (ROP) submitted'), __('30-day extension requested'), __('60th-day RORP submitted (torture cases)'), __('120th-day ROP submitted'), __('Target date of FIR'), __('FIR submitted')] as $heading)
                    <th scope="col">{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $entry)
                @php $case = $entry['case']; $caseNumber = $rows->firstItem() + $loop->index; @endphp
                @foreach ($entry['worksheetRows'] as $values)
                    <tr>
                        <td>{{ $caseNumber }}</td>
                        <th scope="row"><a href="{{ route('reports.show', $case) }}">{{ $case->docket_no }}</a></th>
                        @foreach (array_slice($values, 2) as $value)
                            {{-- Title, incident and source follow the CHR worksheet's column order. --}}
                            <td @class(['worksheet-narrative' => in_array($loop->index, [0, 10, 11])])>{{ $value === null || $value === '' ? '—' : $value }}</td>
                        @endforeach
                        <td>{{ $case->case_type ?: '—' }}</td>
                        <td class="worksheet-narrative">{{ $case->action_taken ?: '—' }}</td>
                        <td>@include('cases.partials.status-badge', ['status' => $case->status])</td>
                        <td>{{ $case->docket_phase ?? '—' }}</td>
                        @if ($officeWide)<td>{{ $case->investigator?->full_name ?? '—' }}</td>@endif
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</div>
</div>

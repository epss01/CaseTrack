<section class="card mb-4" aria-labelledby="attention-heading">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="mb-0" id="attention-heading">{{ __('Needs attention') }}</h2>
        <a href="{{ route('alerts.index') }}">{{ __('View all alerts') }}</a>
    </div>
    <div class="card-body">
        <p class="text-muted">{{ __('Up to five cases with overdue obligations or obligations due within 14 days, earliest deadline first.') }}</p>
        @if ($attentionRows)
            <div class="table-responsive" tabindex="0" role="region" aria-labelledby="attention-heading">
                <table class="table table-data align-middle mb-0">
                    <caption class="visually-hidden">{{ __('Cases needing attention and their next outstanding obligation.') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Case') }}</th>
                            @if ($officeWide)<th scope="col">{{ __('Investigator') }}</th>@endif
                            <th scope="col">{{ __('Obligation') }}</th>
                            <th scope="col">{{ __('Due date') }}</th>
                            <th scope="col">{{ __('Deadline status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attentionRows as $row)
                            <tr>
                                <th scope="row">
                                    <a class="text-nowrap"
                                       href="{{ route('cases.show', $row['case']) }}#case-timeline"
                                       data-case-drawer
                                       data-drawer-tab="timeline"
                                       data-drawer-docket="{{ $row['case']->docket_no }}"
                                       data-drawer-title="{{ $row['case']->case_title }}">{{ $row['case']->docket_no }}</a>
                                    <span class="d-block fw-normal">{{ $row['case']->case_title }}</span>
                                </th>
                                @if ($officeWide)<td>@include('partials.investigator-pill', ['investigator' => $row['case']->investigator])</td>@endif
                                <td>{{ $row['milestone']['label'] }}</td>
                                <td class="text-nowrap">{{ $row['milestone']['deadline']->format('d M Y') }}</td>
                                <td>@include('partials.deadline-badge', ['status' => $row['milestone']['status']])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            @include('partials.empty-state', [
                'title' => __('No tracked deadlines need attention'),
                'description' => __('No tracked obligations are overdue or due within 14 days.'),
                'icon' => 'check-circle',
                'compact' => true,
            ])
        @endif
        @include('partials.unassessable-deadlines')
    </div>
</section>

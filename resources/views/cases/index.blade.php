@extends('layouts.app')

@section('title', Auth::user()->isSupervisor() ? __('All Cases') : __('My Cases'))

@section('content')
<div class="container-fluid container-wide record-spacing">
    <div class="row justify-content-center">
        <div class="col-12">
            <div class="page-heading page-heading--sticky">
                <div>
                    <h1>{{ Auth::user()->isSupervisor() ? __('All cases') : __('My cases') }}</h1>
                    <p class="text-muted mb-0">{{ Auth::user()->isSupervisor() ? Auth::user()->office_region : __('Cases assigned to you') }}</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @can('create', App\Models\CaseModel::class)
                        <a href="{{ route('cases.import.create') }}" class="btn btn-outline-primary">{{ __('Import cases') }}</a>
                    @endcan
                    @can('create', App\Models\CaseModel::class)
                        <a href="{{ route('cases.create') }}" class="btn btn-primary">{{ __('New case') }}</a>
                    @endcan
                </div>
            </div>
            <div class="subheader-stack">
                <p class="small">{{ __('Unknown torture-case classifications in your authorized caseload: :active active / :total overall.', ['active' => $unknownActive, 'total' => $unknownTotal]) }}</p>
                <p class="small text-muted">{{ __('Preflight checks stored dates; it does not certify that every case has been classified.') }}</p>
            </div>
            <div class="card filter-panel mb-4">
                <div class="card-body">
                    @php
                        $selectedStatuses = old('status', $statusFilters ?? []);
                        $selectedStatuses = \App\Support\MultiValueFilter::strings($selectedStatuses);
                        $statusOptions = collect(array_keys(App\Models\CaseModel::STATUS_COLOURS))
                            ->mapWithKeys(fn ($s) => [$s => __($s)])
                            ->all();

                        $currentQuery = array_filter([
                            'search' => filled($search) ? $search : null,
                            'classification' => $classification === 'unknown' ? 'unknown' : null,
                            'status' => \App\Support\MultiValueFilter::collapse($statusFilters ?? []),
                            'deadlines' => $unassessableDeadlines ? 'unassessable' : null,
                            'view' => $view,
                        ], static fn ($v) => $v !== null);
                        $activeChips = [];
                        if (filled($search)) {
                            $activeChips[] = [
                                'label' => __('Search'),
                                'value' => $search,
                                'removeUrl' => route('cases.index', \App\Support\MultiValueFilter::withoutValue($currentQuery, 'search')),
                            ];
                        }
                        if ($classification === 'unknown') {
                            $activeChips[] = [
                                'label' => __('Classification'),
                                'value' => __('Unknown'),
                                'removeUrl' => route('cases.index', \App\Support\MultiValueFilter::withoutValue($currentQuery, 'classification')),
                            ];
                        }
                        foreach ($statusFilters ?? [] as $activeStatus) {
                            $activeChips[] = [
                                'label' => __('Status'),
                                'value' => __($activeStatus),
                                'removeUrl' => route('cases.index', \App\Support\MultiValueFilter::withoutValue($currentQuery, 'status', $activeStatus)),
                            ];
                        }
                        if ($unassessableDeadlines) {
                            $activeChips[] = [
                                'label' => __('Deadlines'),
                                'value' => __('Unassessable'),
                                'removeUrl' => route('cases.index', \App\Support\MultiValueFilter::withoutValue($currentQuery, 'deadlines')),
                            ];
                        }
                        $hasAnyFilter = filled($search) || ($statusFilters ?? []) !== [] || $classification === 'unknown' || $unassessableDeadlines;
                    @endphp
                    <form data-submit-feedback method="GET" action="{{ route('cases.index') }}">
                        <input type="hidden" name="view" value="{{ $view }}">
                        @if ($unassessableDeadlines)
                            <input type="hidden" name="deadlines" value="unassessable">
                        @endif
                        <div class="filter-fields">
                            <div class="filter-field">
                                <label for="search" class="form-label">{{ __('Docket no., title, or party name') }}</label>
                                <input type="text" class="form-control @error('search') is-invalid @enderror"
                                       id="search" name="search" value="{{ is_string(old('search', $search)) ? old('search', $search) : '' }}"
                                       autocomplete="off">
                                @error('search')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-actions">
                                @include('partials.filter-controls', ['panelId' => 'cases-filters', 'clearUrl' => null, 'activeFilters' => [], 'activeChips' => $activeChips])
                                @if ($hasAnyFilter)
                                    <a href="{{ route('cases.index', ['view' => $view]) }}" class="btn btn-outline-secondary">
                                        {{ __('Clear filters') }}
                                    </a>
                                @endif
                                <button type="submit" class="btn btn-primary">
                                    @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                                </button>
                            </div>
                        </div>
                        <div id="cases-filters" class="collapse @if ($errors->any()) show @endif">
                            <div class="pt-3">
                                <div class="filter-fields">
                                    <div class="filter-field">
                                        @include('partials.multi-select', [
                                            'id' => 'case-status',
                                            'name' => 'status',
                                            'label' => __('Status'),
                                            'placeholder' => __('All statuses'),
                                            'options' => $statusOptions,
                                            'selected' => $selectedStatuses,
                                        ])
                                    </div>
                                    <div class="filter-field">
                                        <div class="form-check form-switch ct-switch">
                                            <input id="classification" class="form-check-input @error('classification') is-invalid @enderror" type="checkbox" role="switch" name="classification" value="unknown"
                                                   @checked(old('classification', session()->hasOldInput() ? null : $classification) === 'unknown') @error('classification') aria-invalid="true" aria-describedby="classification-error" @enderror>
                                            <label for="classification" class="form-check-label">{{ __('Unknown classification only') }}</label>
                                        </div>
                                        @error('classification')<span id="classification-error" class="invalid-feedback d-block" role="alert">{{ $message }}</span>@enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div class="d-flex align-items-center gap-1">
                            <p class="mb-0 fw-semibold">{{ trans_choice('{1} :count case|[0,*] :count cases', $cases->total()) }}</p>
                            @include('partials.info-toggle', ['helpId' => 'cases-record-help', 'helpLabel' => __('What do status and year grouping mean?')])
                        </div>
                        <nav class="btn-group" aria-label="{{ __('Case view') }}">
                            @foreach (['folders' => __('Folder view'), 'list' => __('List view')] as $mode => $label)
                                <a href="{{ route('cases.index', array_merge(request()->only('search', 'page', 'classification', 'status', 'deadlines'), ['view' => $mode])) }}"
                                   class="btn icon-control {{ $view === $mode ? 'btn-primary' : 'btn-outline-primary' }}"
                                   aria-label="{{ $label }}" title="{{ $label }}" data-view-toggle
                                   @if ($view === $mode) aria-current="page" @endif>
                                    @include('partials.icon', ['name' => $mode === 'folders' ? 'grid' : 'list'])
                                </a>
                            @endforeach
                        </nav>
                    </div>
                    <div id="cases-record-help" class="collapse">
                        <div class="info-panel mb-3">
                            @include('cases.partials.record-label-help', ['contentOnly' => true])
                        </div>
                    </div>
                    @if ($unassessableDeadlines)
                        <p class="mb-3">{{ __('Showing active cases with no docket date or timeline.') }}</p>
                    @endif
                    @if ($classification === 'unknown')
                        <p class="mb-3">{{ __('Active cases are shown first. Use Review classification to check the case records before choosing Yes or No. Otherwise keep Unknown; the 60-day deadline is not evaluated.') }}</p>
                    @endif

                    @if ($cases->isEmpty())
                        @if ($cases->total() > 0)
                            @include('partials.empty-state', [
                                'title' => __('No cases on this page'),
                                'description' => __('Matching cases are available on another page.'),
                                'icon' => 'folder',
                                'actionUrl' => route('cases.index', array_merge(request()->only('search', 'classification', 'status', 'deadlines', 'view'), ['page' => 1])),
                                'actionLabel' => __('Return to the first page'),
                            ])
                        @elseif ($classification === 'unknown' && blank($search) && ($statusFilters ?? []) === [] && ! $unassessableDeadlines)
                            @include('partials.empty-state', [
                                'title' => __('No unknown classifications to review'),
                                'description' => __('No cases in your authorized caseload currently have an Unknown classification.'),
                                'icon' => 'check-circle',
                                'actionUrl' => route('cases.index', ['view' => $view]),
                                'actionLabel' => __('View all cases'),
                            ])
                        @elseif ($hasAnyFilter)
                            @include('partials.empty-state', [
                                'title' => __('No cases match these filters'),
                                'description' => __('Try a different search or remove one of the active filter chips.'),
                                'icon' => 'filter',
                                'actionUrl' => route('cases.index', ['view' => $view]),
                                'actionLabel' => __('Clear filters'),
                            ])
                        @else
                            @include('partials.empty-state', [
                                'title' => __('No cases available'),
                                'description' => __('No cases are available in your current caseload.'),
                                'icon' => 'folder',
                                'actionUrl' => Auth::user()->can('create', App\Models\CaseModel::class) ? route('cases.create') : null,
                                'actionLabel' => Auth::user()->can('create', App\Models\CaseModel::class) ? __('New case') : null,
                            ])
                        @endif
                    @else
                        @if ($view === 'folders')
                            <ul class="case-folders list-unstyled">
                                @foreach ($cases as $case)
                                    <li>
                                        <a class="case-folder"
                                           href="{{ $classification === 'unknown' ? route('cases.edit', [$case, 'classification' => 'unknown']) : route('cases.show', $case) }}"
                                           @if ($classification !== 'unknown')
                                               data-case-drawer
                                               data-drawer-docket="{{ $case->docket_no }}"
                                               data-drawer-title="{{ $case->case_title }}"
                                           @endif>
                                            <span class="case-folder__top">
                                                <span class="case-folder__icon" aria-hidden="true">@include('partials.icon', ['name' => 'folder'])</span>
                                                @if (Auth::user()->isSupervisor())
                                                    @php($investigator = $case->investigator)
                                                    <span @class(['case-folder__assignee', 'case-folder__assignee--unassigned' => ! $investigator])
                                                          @if ($investigator) title="{{ __('Investigator: :name', ['name' => $investigator->full_name]) }}" @endif>
                                                        @if ($investigator)
                                                            <span class="case-folder__avatar case-folder__avatar--{{ $investigator->id % 6 }}" aria-hidden="true">{{ $investigator->initials }}</span>
                                                            <span class="case-folder__assignee-name">
                                                                <span class="visually-hidden">{{ __('Investigator') }}: </span>{{ $investigator->full_name }}
                                                            </span>
                                                        @else
                                                            <span class="case-folder__assignee-name text-muted">
                                                                <span class="visually-hidden">{{ __('Investigator') }}: </span>{{ __('Unassigned') }}
                                                            </span>
                                                        @endif
                                                    </span>
                                                @endif
                                            </span>
                                            <span class="case-folder__docket">{{ $case->docket_no }}</span>
                                            <span class="case-folder__title">{{ $case->case_title }}</span>
                                            <span class="case-folder__status">@include('cases.partials.status-badge', ['status' => $case->status])</span>
                                            <span class="case-folder__meta">
                                                <span class="case-folder__meta-row">
                                                    <span class="case-folder__meta-label">{{ __('Year grouping') }}</span>
                                                    <span class="case-folder__meta-value">{{ $case->docket_phase ?? '—' }}</span>
                                                </span>
                                                <span class="case-folder__meta-row">
                                                    <span class="case-folder__meta-label">{{ __('Docketed') }}</span>
                                                    <span class="case-folder__meta-value">{{ $case->timeline?->date_of_docket?->format('d M Y') ?? '—' }}</span>
                                                </span>
                                                <span class="case-folder__meta-row">
                                                    <span class="case-folder__meta-label" aria-hidden="true">{{ __('Complexity') }}</span>
                                                    <span class="case-folder__meta-value case-folder__complexity">@include('cases.partials.weight-meter', ['weight' => $case->complexity_weight])</span>
                                                </span>
                                            </span>
                                            @if ($classification === 'unknown')<span class="case-folder__action small">{{ __('Review classification') }}</span>@endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                        <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Case records') }}">
                            <table class="table table-striped align-middle table-data">
                                <caption class="visually-hidden">{{ __('Cases, with docket number, title, status, complexity and date of docket.') }}</caption>
                                <thead>
                                    <tr>
                                        <th scope="col">{{ __('Docket No.') }}</th>
                                        <th scope="col" class="col-title">{{ __('Title') }}</th>
                                        <th scope="col">{{ __('Status') }}</th>
                                        <th scope="col">{{ __('Year grouping') }}</th>
                                        <th scope="col">{{ __('Complexity') }}</th>
                                        <th scope="col">{{ __('Date of Docket') }}</th>
                                        @if (Auth::user()->isSupervisor())
                                            <th scope="col">{{ __('Investigator') }}</th>
                                        @endif
                                        <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($cases as $case)
                                        <tr>
                                            <td class="text-nowrap">{{ $case->docket_no }}</td>
                                            <td class="col-title">{{ $case->case_title }}</td>
                                            <td>@include('cases.partials.status-badge', ['status' => $case->status])</td>
                                            <td>{{ $case->docket_phase ?? '—' }}</td>
                                            <td>@include('cases.partials.weight-meter', ['weight' => $case->complexity_weight])</td>
                                            <td class="text-nowrap">{{ $case->timeline?->date_of_docket?->format('d M Y') ?? '—' }}</td>
                                            @if (Auth::user()->isSupervisor())
                                                <td>{{ $case->investigator?->full_name }}</td>
                                            @endif
                                            <td class="text-end">
                                                <a href="{{ $classification === 'unknown' ? route('cases.edit', [$case, 'classification' => 'unknown']) : route('cases.show', $case) }}"
                                                   class="btn btn-sm btn-outline-primary"
                                                   @if ($classification !== 'unknown')
                                                       data-case-drawer
                                                       data-drawer-docket="{{ $case->docket_no }}"
                                                       data-drawer-title="{{ $case->case_title }}"
                                                   @endif>
                                                    {{ $classification === 'unknown' ? __('Review classification') : __('View') }}<span class="visually-hidden"> {{ __('case') }} {{ $case->docket_no }}</span>
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endif

                        {{ $cases->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

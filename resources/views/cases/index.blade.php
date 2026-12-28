@extends('layouts.app')

@section('title', Auth::user()->isSupervisor() ? __('All Cases') : __('My Cases'))

@section('content')
<div class="container-fluid container-wide record-spacing">
    <div class="row justify-content-center">
        <div class="col-12">
            <div class="page-heading">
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
                        $activeFilters = [];
                        if (filled($search)) $activeFilters[__('Search')] = $search;
                        if ($classification === 'unknown') $activeFilters[__('Classification')] = __('Unknown');
                        if (filled($statusFilter)) $activeFilters[__('Status')] = $statusFilter;
                        if ($unassessableDeadlines) $activeFilters[__('Deadlines')] = __('Unassessable');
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
                                @include('partials.filter-controls', ['panelId' => 'cases-filters', 'clearUrl' => null])
                                @if (filled($search) || filled($statusFilter) || $classification === 'unknown' || $unassessableDeadlines)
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
                                        <label for="case-status" class="form-label">{{ __('Status') }}</label>
                                        <select id="case-status" name="status" class="form-select @error('status') is-invalid @enderror"
                                                @error('status') aria-invalid="true" aria-describedby="case-status-error" @enderror>
                                            <option value="">{{ __('All statuses') }}</option>
                                            @foreach (array_keys(App\Models\CaseModel::STATUS_COLOURS) as $statusOption)
                                                <option value="{{ $statusOption }}" @selected(old('status', $statusFilter) === $statusOption)>{{ __($statusOption) }}</option>
                                            @endforeach
                                        </select>
                                        @error('status')<span id="case-status-error" class="invalid-feedback" role="alert">{{ $message }}</span>@enderror
                                    </div>
                                    <div class="filter-field">
                                <div class="form-check d-flex align-items-center gap-2 ps-0">
                                    <input id="classification" class="form-check-input ms-0 mt-0 flex-shrink-0 @error('classification') is-invalid @enderror" type="checkbox" name="classification" value="unknown"
                                           @checked(old('classification', session()->hasOldInput() ? null : $classification) === 'unknown') @error('classification') aria-invalid="true" aria-describedby="classification-error" @enderror>
                                    <label for="classification" class="form-check-label py-3">{{ __('Unknown classification only') }}</label>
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
                    @if (session('status'))
                        <div class="alert alert-success" role="alert">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if ($cases->isEmpty())
                        @if ($cases->total() > 0)
                            <h2 class="h6">{{ __('No cases on this page') }}</h2>
                            <p>{{ __('Matching cases are available on another page.') }}</p>
                            <a href="{{ route('cases.index', array_merge(request()->only('search', 'classification', 'status', 'deadlines', 'view'), ['page' => 1])) }}">{{ __('Return to the first page') }}</a>
                        @elseif ($classification === 'unknown' && blank($search) && blank($statusFilter) && ! $unassessableDeadlines)
                            <h2 class="h6">{{ __('No unknown classifications to review') }}</h2>
                            <p>{{ __('No cases in your authorized caseload currently have an Unknown classification.') }}</p>
                            <a href="{{ route('cases.index', ['view' => $view]) }}">{{ __('View all cases') }}</a>
                        @elseif (filled($search) || filled($statusFilter) || $classification === 'unknown' || $unassessableDeadlines)
                            <h2 class="h6">{{ __('No cases match these filters') }}</h2>
                            <p>{{ __('Try a different search or clear the filters.') }}</p>
                            <a href="{{ route('cases.index', ['view' => $view]) }}">{{ __('Clear filters') }}</a>
                        @else
                            <h2 class="h6">{{ __('No cases available') }}</h2>
                            <p class="mb-0">{{ __('No cases are available in your current caseload.') }}</p>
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

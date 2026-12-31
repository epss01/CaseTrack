@extends('layouts.app')

@section('title', __('CHR monitoring worksheet'))

@php
    $user = Auth::user();
    $officeWide = $user->isSupervisor();
@endphp

@section('content')
<div class="container-fluid container-wide record-spacing">
    <div class="row justify-content-center">
        <div class="col-12">
            @include('reports.partials.navigation')

            <div class="identity-bar mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <div class="report-title d-flex align-items-center gap-2">
                        <h1 class="identity-bar__title">
                            <span class="identity-bar__name">
                                {{ __('CHR monitoring worksheet') }}
                            </span>
                        </h1>
                        @include('partials.info-toggle', ['helpId' => 'report-about', 'helpLabel' => __('About this report')])
                        </div>

                        <div class="identity-bar__meta">
                            {{ $user->office_region }} &middot; {{ $officeWide ? __('Office-wide') : __('My cases') }}
                        </div>
                    </div>

                    <div class="report-header-actions">
                        <div class="report-downloads">
                        <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('reports.export-excel', $filters) }}" class="btn btn-sm btn-primary">{{ __('Download CHR Excel') }}</a>
                        <a href="{{ route('reports.export', $filters) }}" class="btn btn-sm btn-outline-primary">
                            {{ __('Download CSV') }}
                        </a>
                        </div>
                        <p class="small mt-2 mb-0">{{ __('Downloads include all matching cases.') }}</p>
                        </div>
                    </div>
                </div>

                <div id="report-about" class="collapse">
                    <div class="report-help info-panel mt-3">
                        <p>{{ __('Review the CHR monitoring fields below, or download every matching case as an Excel workbook with one worksheet per investigator. The table is paginated; downloads include all matching cases.') }}</p>
                        <p class="small fw-semibold">{{ __('About downloads and re-importing') }}</p>
                        <p class="small mb-0">{{ __('CHR Excel follows the office template, including extra rows for people and recorded submission dates. It omits CaseTrack-only fields such as case type, specific action taken, progress status, and complexity and is not a complete backup. Import reads the active worksheet only, previews new cases, and rejects existing docket numbers. The simpler CSV download includes thirteen columns covering case type, specific action taken, status, and deadlines.') }}</p>
                    </div>
                </div>

                <div class="identity-bar__divider"></div>

                <div class="row row-cols-2 row-cols-lg-3 g-3">
                    <div class="col">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'folder'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Cases in report') }}</span>
                                <span class="stat-tile__value">{{ $caseCount }}</span>
                                <span class="stat-tile__note">{{ $filters === [] ? __('no filter applied') : __('matching the filter') }}</span>
                            </span>
                        </div>
                    </div>

                    <div class="col">
                        <div class="stat-tile">
                            <span class="stat-tile__icon">@include('partials.icon', ['name' => 'layers'])</span>
                            <span>
                                <span class="stat-tile__label">{{ __('Total complexity') }}</span>
                                <span class="stat-tile__value">{{ $weightTotal }}</span>
                            </span>
                        </div>
                    </div>

                    @if ($excludedCount > 0)
                        <div class="col">
                            <div class="stat-tile">
                                <span class="stat-tile__icon">@include('partials.icon', ['name' => 'alert-triangle'])</span>
                                <span>
                                    <span class="stat-tile__label">{{ __('Not counted') }}</span>
                                    <span class="stat-tile__value">{{ $excludedCount }}</span>
                                    <span class="stat-tile__note">{{ __('no timeline recorded') }}</span>
                                </span>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <div class="card" id="monitoring-records">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <h2 class="h6 mb-0">{{ __('Monitoring records') }}</h2>
                        @include('partials.info-toggle', ['helpId' => 'report-record-help', 'helpLabel' => __('What do status and year grouping mean?')])
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <span class="badge badge-soft-blue">{{ $caseCount }}</span>
                        @include('reports.partials.filter-controls', ['panelId' => 'worksheet-filters', 'clearUrl' => route('reports.index'), 'summaryTarget' => 'worksheet-filter-summary'])
                    </div>
                </div>

                <div class="card-body">
                    @include('reports.partials.filter-controls', ['panelId' => 'worksheet-filters', 'clearUrl' => route('reports.index'), 'summaryOnly' => true, 'summaryTarget' => 'worksheet-filter-summary'])

                    <div id="worksheet-filters" class="collapse @if ($errors->any()) show @endif">
                    <div class="card filter-panel mb-4">
                        <div class="card-body">
                            <p class="mb-3">{{ __('Filters apply to the entire report and downloads.') }}</p>
                            <form data-submit-feedback method="GET" action="{{ route('reports.index') }}">
                                <div class="filter-fields">
                                    <div class="filter-field">
                                        <label for="from" class="form-label">{{ __('Docketed from') }}</label>
                                        <input type="date" class="form-control @error('from') is-invalid @enderror"
                                               id="from" name="from" value="{{ old('from', $filters['from'] ?? '') }}">
                                        @error('from')
                                            <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                        @enderror
                                    </div>

                                    <div class="filter-field">
                                        <label for="to" class="form-label">{{ __('Docketed to') }}</label>
                                        <input type="date" class="form-control @error('to') is-invalid @enderror"
                                               id="to" name="to" value="{{ old('to', $filters['to'] ?? '') }}">
                                        @error('to')
                                            <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                        @enderror
                                    </div>

                                    @if ($officeWide)
                                        <div class="filter-field">
                                            @include('partials.multi-select', [
                                                'id' => 'report-investigator',
                                                'name' => 'investigator_id',
                                                'label' => __('Investigator'),
                                                'placeholder' => __('All investigators'),
                                                'options' => $investigators->mapWithKeys(fn ($inv) => [(string) $inv->id => $inv->full_name])->all(),
                                                'selected' => old('investigator_id', $filters['investigator_id'] ?? []),
                                            ])
                                        </div>
                                    @endif

                                    <div class="filter-field">
                                        @include('partials.multi-select', [
                                            'id' => 'report-status',
                                            'name' => 'status',
                                            'label' => __('Status'),
                                            'placeholder' => __('All statuses'),
                                            'options' => collect(array_keys(App\Models\CaseModel::STATUS_COLOURS))->mapWithKeys(fn ($s) => [$s => __($s)])->all(),
                                            'selected' => old('status', $filters['status'] ?? []),
                                        ])
                                    </div>

                                    <div class="filter-actions">
                                        @if ($filters !== [])
                                            <a href="{{ route('reports.index') }}" class="btn btn-outline-secondary">
                                                {{ __('Clear filters') }}
                                            </a>
                                        @endif
                                        <button type="submit" class="btn btn-primary">
                                            @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    </div>

                    <div id="report-record-help" class="collapse">
                        <div class="report-help info-panel small mb-3">
                            @include('cases.partials.record-label-help', ['contentOnly' => true])
                        </div>
                    </div>
                    <section class="worksheet-status-summary mb-4" aria-labelledby="worksheet-status-title">
                        <h3 class="h6 mb-2" id="worksheet-status-title">{{ __('Cases by status') }} &middot; {{ __(':count total', ['count' => number_format($caseCount)]) }}</h3>
                        @if ($caseCount > 0)
                            @php
                                $statusCounts = array_fill_keys(array_keys(App\Models\CaseModel::STATUS_COLOURS), 0);
                                $statusCounts = array_replace($statusCounts, $byStatus->all());
                            @endphp
                            <dl class="d-flex flex-wrap gap-2 mb-0">
                                @foreach ($statusCounts as $statusLabel => $statusCount)
                                    <div class="d-flex align-items-center gap-2">
                                        <dt>@include('cases.partials.status-badge', ['status' => $statusLabel])</dt>
                                        <dd class="mb-0"><strong>{{ number_format($statusCount) }}</strong></dd>
                                    </div>
                                @endforeach
                            </dl>
                        @else
                            <p class="small mb-0">{{ __('No matching cases.') }}</p>
                        @endif
                    </section>

                    @if ($rows->isEmpty())
                        @if ($rows->total() > 0)
                            @include('partials.empty-state', [
                                'title' => __('No results on this page'),
                                'description' => __('Results are available on another page.'),
                                'icon' => 'layers',
                                'actionUrl' => route('reports.index', $filters),
                                'actionLabel' => __('Return to first page'),
                            ])
                        @else
                            @if ($filters)
                                @include('partials.empty-state', [
                                    'title' => __('No cases match these filters'),
                                    'description' => __('Change the selected filters or clear them to view your available cases.'),
                                    'icon' => 'filter',
                                    'actionUrl' => route('reports.index'),
                                    'actionLabel' => __('Clear filters'),
                                ])
                            @else
                                @include('partials.empty-state', [
                                    'title' => __('No cases available for reporting'),
                                    'description' => __('No cases are available in your authorized caseload.'),
                                    'icon' => 'folder',
                                    'actionUrl' => route('cases.index'),
                                    'actionLabel' => __('View cases'),
                                ])
                            @endif
                        @endif
                    @else
                        @include('reports.partials.worksheet')
                        {{ $rows->links() }}
                    @endif

                    @if ($excludedCount > 0)
                        <p class="text-muted small mb-0 mt-3">
                            {{ trans_choice(
                                '{1} :n case is excluded by the date range because it has no timeline recorded.|[2,*] :n cases are excluded by the date range because they have no timeline recorded.',
                                $excludedCount,
                                ['n' => $excludedCount]
                            ) }}
                        </p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@php
    $timeline = $case->timeline;
    $peopleTotal = $case->complainants->count() + $case->victims->count() + $case->respondents->count();
    $reopening = $case->status === \App\Models\CaseModel::STATUS_CLOSED;
    $closureLabel = $reopening ? __('Reopen case') : __('Close case');
    $hasActions = Auth::user()->can('update', $case)
        || Auth::user()->can('changeClosure', $case)
        || Auth::user()->can('reassign', $case)
        || Auth::user()->can('delete', $case);

    $nonTortureSixtyDayLabel = $case->is_torture_case === false ? __('Not applicable (non-torture case)') : null;
    $timelineFields = [
        __('Date of Docket') => $timeline?->date_of_docket?->format('d M Y'),
        __('Date of Submission (ROP)') => $timeline?->date_submission_rop?->format('d M Y'),
        __('30-Day Extension') => $timeline?->extension_30_days?->format('d M Y'),
        __('Submission (60th Day)') => $timeline?->submission_60th_day?->format('d M Y') ?? $nonTortureSixtyDayLabel,
        __('Submission (60th Day RORP)') => $timeline?->date_submission_60th_day_rorp?->format('d M Y') ?? $nonTortureSixtyDayLabel,
        __('Submission (120th Day)') => $timeline?->submission_120th_day?->format('d M Y'),
        __('Target Date (FIR)') => $timeline?->target_date_fir?->format('d M Y'),
        __('30-Day Extension Request Date') => $timeline?->date_extension_30_days_requested?->format('d M Y'),
        __('120th-Day ROP Submission Date') => $timeline?->date_submission_120th_day_rop?->format('d M Y'),
        __('Date FIR Submitted') => $timeline?->date_fir_submitted?->format('d M Y'),
        __('Submitted To') => $timeline?->date_submitted_to,
    ];
@endphp

<div id="case-drawer-fragment"
     data-drawer-view="show"
     data-case-id="{{ $case->id }}"
     data-docket="{{ $case->docket_no }}"
     data-title="{{ $case->case_title }}"
     data-full-url="{{ route('cases.show', $case) }}">
    <template data-drawer-status-template>
        @include('cases.partials.status-badge', ['status' => $case->status])
    </template>

    @if (session('status'))
        <template data-drawer-toast-template data-toast-type="success">{{ session('status') }}</template>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger mb-3" role="alert">
            <p class="fw-semibold mb-1">{{ __('The case was not changed.') }}</p>
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="case-drawer__tabs section-nav" role="tablist" aria-label="{{ __('Case sections') }}">
        <button type="button" class="case-drawer__tab" role="tab" id="drawer-tab-overview"
                aria-controls="drawer-panel-overview" aria-selected="true" data-drawer-tab="overview">
            {{ __('Overview') }}
        </button>
        <button type="button" class="case-drawer__tab" role="tab" id="drawer-tab-people"
                aria-controls="drawer-panel-people" aria-selected="false" tabindex="-1" data-drawer-tab="people">
            {{ __('People') }} <span class="badge badge-soft-slate ms-1">{{ $peopleTotal }}</span>
        </button>
        <button type="button" class="case-drawer__tab" role="tab" id="drawer-tab-timeline"
                aria-controls="drawer-panel-timeline" aria-selected="false" tabindex="-1" data-drawer-tab="timeline">
            {{ __('Timeline') }}
        </button>
        @if ($hasActions)
            <button type="button" class="case-drawer__tab" role="tab" id="drawer-tab-actions"
                    aria-controls="drawer-panel-actions" aria-selected="false" tabindex="-1" data-drawer-tab="actions">
                {{ __('Actions') }}
            </button>
        @endif
    </div>

    <div id="drawer-panel-overview" role="tabpanel" aria-labelledby="drawer-tab-overview" data-drawer-panel="overview">
        <div class="card mb-3">
            <dl class="card-body row g-3 mb-0">
                <div class="col-sm-6">
                    <dt class="small text-muted mb-1">{{ __('Assigned investigator') }}</dt>
                    <dd class="mb-0">@include('partials.investigator-pill', ['investigator' => $case->investigator, 'class' => 'investigator-pill--fluid'])</dd>
                </div>
                <div class="col-sm-6">
                    <dt class="small text-muted mb-1">{{ __('Complexity Weight') }}</dt>
                    <dd class="mb-0">
                        @include('cases.partials.weight-meter', ['weight' => $case->complexity_weight])
                        <span class="small text-muted ms-1">{{ $case->complexity_weight }}/5</span>
                    </dd>
                </div>
                <div class="col-12">
                    <dt class="small text-muted mb-1">{{ __('Next outstanding obligation') }}</dt>
                    <dd class="mb-0">
                        @if ($case->status === \App\Models\CaseModel::STATUS_CLOSED)
                            {{ __('Case closed. See the recorded timeline.') }}
                        @elseif ($timeline?->date_of_docket === null)
                            {{ __('Deadline unavailable: no docket date or timeline recorded.') }}
                        @elseif ($nextObligation)
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span>{{ $nextObligation['label'] }} · {{ $nextObligation['deadline']->format('d M Y') }}</span>
                                @include('partials.deadline-badge', ['status' => $nextObligation['status']])
                            </div>
                        @else
                            {{ __('No outstanding tracked obligations.') }}
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center gap-2">
                <h3 class="h6 mb-0">{{ __('Case details') }}</h3>
                @can('update', $case)
                    <a href="{{ route('cases.edit', $case) }}" class="btn btn-sm btn-outline-primary" data-drawer-load data-drawer-subview="{{ __('Edit case') }}">
                        {{ __('Edit case') }}
                    </a>
                @endcan
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">{{ __('Docket No.') }}</dt>
                    <dd class="col-sm-8">{{ $case->docket_no }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Case Title') }}</dt>
                    <dd class="col-sm-8">{{ $case->case_title }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Case Type') }}</dt>
                    <dd class="col-sm-8">{{ $case->case_type ?: '—' }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Office Region') }}</dt>
                    <dd class="col-sm-8">{{ $case->investigator?->office_region ?? '—' }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Source of Information') }}</dt>
                    <dd class="col-sm-8">{{ $case->source_info ?: '—' }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Torture Case') }}</dt>
                    <dd class="col-sm-8">
                        {{ is_null($case->is_torture_case) ? __('Not determined') : ($case->is_torture_case ? __('Yes') : __('No')) }}
                    </dd>

                    <dt class="col-sm-4 text-muted">{{ __('Date Encoded') }}</dt>
                    <dd class="col-sm-8">{{ $case->created_at?->format('d M Y') ?? '—' }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Incident Details') }}</dt>
                    <dd class="col-sm-8">{{ $case->incident_details }}</dd>

                    <dt class="col-sm-4 text-muted">{{ __('Specific Action Taken') }}</dt>
                    <dd class="col-sm-8 mb-0">{{ $case->action_taken ?: '—' }}</dd>
                </dl>
            </div>
        </div>
    </div>

    <div id="drawer-panel-people" role="tabpanel" aria-labelledby="drawer-tab-people" data-drawer-panel="people" hidden>
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="h6 mb-0">{{ __('Complainants') }} <span class="text-muted">({{ $case->complainants->count() }})</span></h3>
                @can('update', $case)
                    <a href="{{ route('cases.edit', $case) }}" class="btn btn-sm btn-outline-secondary" data-drawer-load data-drawer-subview="{{ __('Edit case') }}">
                        {{ __('Edit people') }}
                    </a>
                @endcan
            </div>
            <div class="card-body">
                @if ($case->complainants->isEmpty())
                    <p class="text-muted mb-0">{{ __('No complainants recorded.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead><tr><th scope="col">{{ __('Name') }}</th></tr></thead>
                            <tbody>
                                @foreach ($case->complainants as $complainant)
                                    <tr><td>{{ $complainant->name }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="h6 mb-0">{{ __('Victims') }} <span class="text-muted">({{ $case->victims->count() }})</span></h3></div>
            <div class="card-body">
                @if ($case->victims->isEmpty())
                    <p class="text-muted mb-0">{{ __('No victims recorded.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Name') }}</th>
                                    <th scope="col">{{ __('Age') }}</th>
                                    <th scope="col">{{ __('Status') }}</th>
                                    <th scope="col">{{ __('Sector') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($case->victims as $victim)
                                    <tr>
                                        <td>{{ $victim->name }}</td>
                                        <td>{{ $victim->age ?? '—' }}</td>
                                        <td>{{ $victim->status }}</td>
                                        <td>{{ $victim->sector }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="h6 mb-0">{{ __('Respondents') }} <span class="text-muted">({{ $case->respondents->count() }})</span></h3></div>
            <div class="card-body">
                @if ($case->respondents->isEmpty())
                    <p class="text-muted mb-0">{{ __('No respondents recorded.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Name') }}</th>
                                    <th scope="col">{{ __('Age') }}</th>
                                    <th scope="col">{{ __('Status') }}</th>
                                    <th scope="col">{{ __('Sector') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($case->respondents as $respondent)
                                    <tr>
                                        <td>{{ $respondent->name }}</td>
                                        <td>{{ $respondent->age ?? '—' }}</td>
                                        <td>{{ $respondent->status ?: '—' }}</td>
                                        <td>{{ $respondent->sector ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div id="drawer-panel-timeline" role="tabpanel" aria-labelledby="drawer-tab-timeline" data-drawer-panel="timeline" hidden>
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center gap-2">
                <h3 class="h6 mb-0">{{ __('Timeline') }}</h3>
                @can('update', $case)
                    <a href="{{ route('cases.timeline.edit', $case) }}" class="btn btn-sm btn-primary" data-drawer-load data-drawer-subview="{{ __('Set timeline') }}">
                        {{ __('Set Timeline') }}
                    </a>
                @endcan
            </div>
            <div class="card-body">
                @include('cases.partials.torture-deadline')
                @if ($timeline)
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <tbody>
                                @foreach ($timelineFields as $label => $value)
                                    <tr>
                                        <th scope="row" class="w-50 fw-normal text-muted">{{ $label }}</th>
                                        <td>{{ $value ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p class="text-muted mb-0">{{ __('No timeline has been recorded for this case yet.') }}</p>
                @endif
                @include('cases.partials.extension-history')
            </div>
        </div>
    </div>

    @if ($hasActions)
        <div id="drawer-panel-actions" role="tabpanel" aria-labelledby="drawer-tab-actions" data-drawer-panel="actions" hidden>
            <div class="d-flex flex-column gap-3">
                @can('update', $case)
                    <div class="card">
                        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h3 class="h6 mb-1">{{ __('Case details and people') }}</h3>
                                <p class="small text-muted mb-0">{{ __('Update title, status, complexity, classification, or party records.') }}</p>
                            </div>
                            <a href="{{ route('cases.edit', $case) }}" class="btn btn-outline-primary" data-drawer-load data-drawer-subview="{{ __('Edit case') }}">
                                {{ __('Edit case') }}
                            </a>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h3 class="h6 mb-1">{{ __('Statutory timeline') }}</h3>
                                <p class="small text-muted mb-0">{{ __('Record ROP, 60th-day, 120th-day, FIR submission dates, or an external torture extension.') }}</p>
                            </div>
                            <a href="{{ route('cases.timeline.edit', $case) }}" class="btn btn-outline-secondary" data-drawer-load data-drawer-subview="{{ __('Set timeline') }}">
                                {{ __('Set timeline') }}
                            </a>
                        </div>
                    </div>
                @endcan

                @can('changeClosure', $case)
                    <div class="card">
                        <div class="card-body">
                            <h3 class="h6 mb-1">{{ $closureLabel }}</h3>
                            <p class="small text-muted mb-3">
                                {{ $reopening
                                    ? __('Choose the active status for this case. Reopening returns it to your active caseload.')
                                    : __('Change this case to Closed? It will leave your active caseload. You can reopen it later.') }}
                            </p>
                            <form data-submit-feedback data-submit-context="{{ $case->docket_no }}" method="POST" action="{{ route('cases.closure.update', $case) }}">
                                @csrf
                                @include('partials.submission-id')
                                @method('PUT')
                                <input type="hidden" name="lock_version" value="{{ $case->lock_version }}">
                                @if ($reopening)
                                    <div class="form-floating mb-3">
                                        <select id="drawer-reopen-status" name="status" class="form-select" required>
                                            <option value="">{{ __('Choose a status') }}</option>
                                            @foreach (\App\Models\CaseModel::STATUS_COLOURS as $status => $colour)
                                                @if ($status !== \App\Models\CaseModel::STATUS_CLOSED)
                                                    <option value="{{ $status }}">{{ $status }}</option>
                                                @endif
                                            @endforeach
                                        </select>
                                        <label for="drawer-reopen-status">{{ __('Status after reopening') }}</label>
                                    </div>
                                @else
                                    <input type="hidden" name="status" value="{{ \App\Models\CaseModel::STATUS_CLOSED }}">
                                @endif
                                <button type="submit" class="btn btn-primary">
                                    @include('partials.submit-label', ['label' => $closureLabel, 'pending' => $reopening ? __('Reopening…') : __('Closing…')])
                                </button>
                                <p class="text-muted small mt-2 mb-0">{{ __('FIR submission is recorded separately in Timeline. This action does not change those dates.') }}</p>
                            </form>
                        </div>
                    </div>
                @endcan

                @can('reassign', $case)
                    <div class="card">
                        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h3 class="h6 mb-1">{{ __('Reassign case') }}</h3>
                                <p class="small text-muted mb-0">{{ __('Move this case to another investigator or correct a mis-entered docket number.') }}</p>
                            </div>
                            <a href="{{ route('cases.reassign.edit', $case) }}" class="btn btn-outline-secondary" data-drawer-load data-drawer-subview="{{ __('Reassign case') }}">
                                {{ __('Reassign') }}
                            </a>
                        </div>
                    </div>
                @endcan

                @can('delete', $case)
                    <div class="card border-danger">
                        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                            <div>
                                <h3 class="h6 text-danger mb-1">{{ __('Delete case') }}</h3>
                                <p class="small text-muted mb-0">{{ __('Soft-delete this case from active lists while retaining its audit record.') }}</p>
                            </div>
                            <a href="{{ route('cases.confirm-delete', $case) }}" class="btn btn-outline-danger" data-drawer-load data-drawer-subview="{{ __('Delete case') }}">
                                {{ __('Delete') }}
                            </a>
                        </div>
                    </div>
                @endcan
            </div>
        </div>
    @endif
</div>

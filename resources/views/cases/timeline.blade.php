@extends('layouts.app')

@php
    $dateFields = [
        'date_of_docket' => __('Date of Docket'),
        'date_submission_rop' => __('Date of Submission (ROP)'),
        'extension_30_days' => __('30-Day Extension'),
        'submission_60th_day' => __('Submission (60th Day)'),
        'date_submission_60th_day_rorp' => __('Submission (60th Day RORP)'),
        'submission_120th_day' => __('Submission (120th Day)'),
        'target_date_fir' => __('Target Date (FIR)'),
        'date_fir_submitted' => __('Date FIR Submitted'),
        'date_extension_30_days_requested' => __('30-Day Extension Request Date'),
        'date_submission_120th_day_rop' => __('120th-Day ROP Submission Date'),
    ];
    $dateGroups = [
        'docket' => ['label' => __('Docket'), 'fields' => ['date_of_docket']],
        'deadlines' => ['label' => __('Deadlines and targets'), 'fields' => ['extension_30_days', 'submission_60th_day', 'submission_120th_day', 'target_date_fir']],
        'submissions' => ['label' => __('Recorded submissions'), 'fields' => ['date_submission_rop', 'date_submission_60th_day_rorp', 'date_fir_submitted', 'date_extension_30_days_requested', 'date_submission_120th_day_rop']],
    ];

    $timelineSections = [];
    if ($case->is_torture_case === true || $timeline?->extension_60th_days) {
        $timelineSections[] = ['id' => 'section-extension', 'label' => __('Extension')];
    }
    $timelineSections[] = ['id' => 'section-docket', 'label' => __('Docket')];
    $timelineSections[] = ['id' => 'section-deadlines', 'label' => __('Deadlines & targets')];
    $timelineSections[] = ['id' => 'section-submissions', 'label' => __('Submissions')];
    if (auth()->user()->isSupervisor()) {
        $timelineSections[] = ['id' => 'section-timeline-reason', 'label' => __('Reason')];
    }
@endphp

@section('title', __('Set timeline'))

@section('content')
<div class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header d-flex align-items-center gap-1">
                    <h1 class="h5 mb-0">{{ __('Set Timeline') }} &mdash; <span class="docket-no">{{ $case->docket_no }}</span></h1>
                    @include('partials.info-toggle', ['helpId' => 'timeline-help-panel', 'helpLabel' => __('About timeline submission dates')])
                </div>

                <div class="card-body">
                    <p><a href="{{ route('cases.edit', $case) }}">{{ __('Edit case details and people') }}</a></p>
                    <div id="timeline-help-panel" class="collapse">
                        <div class="info-panel mb-3">
                            <p id="timeline-help" class="mb-0">{{ __('Extension request and 120th-day ROP submission dates record what happened. They do not grant an extension, change a deadline, or mark the FIR submitted.') }}</p>
                        </div>
                    </div>
                    @include('cases.partials.torture-deadline')
                    <form data-submit-feedback data-form-progress id="case-timeline-form" method="POST" action="{{ route('cases.timeline.update', $case) }}">
                        @csrf
                        @include('partials.submission-id')
                        @method('PUT')
                        <input type="hidden" name="lock_version" value="{{ old('lock_version', $case->lock_version) }}">

                        @include('partials.form-progress', [
                            'sections' => $timelineSections,
                            'label' => __('Timeline progress'),
                        ])

                        @error('lock_version')<div class="alert alert-warning" role="alert">{{ $message }}</div>@enderror

                        @if ($case->is_torture_case === true || $timeline?->extension_60th_days)
                            <fieldset class="mb-4" id="section-extension" data-progress-section>
                                <legend class="h6 float-none">{{ __('External torture-case extension') }}</legend>
                                <input type="hidden" name="torture_extension_granted" value="0">
                                <div class="form-check form-switch ct-switch mb-2">
                                    <input class="form-check-input @error('torture_extension_granted') is-invalid @enderror" id="torture_extension_granted" type="checkbox" role="switch" name="torture_extension_granted" value="1"
                                           @checked(old('torture_extension_granted', $timeline?->extension_60th_days !== null)) aria-describedby="extension-help @error('torture_extension_granted') extension-error @enderror" @error('torture_extension_granted') aria-invalid="true" @enderror>
                                    <label class="form-check-label" for="torture_extension_granted">{{ __('Externally granted 30-day extension') }}</label>
                                </div>
                                <p id="extension-help" class="form-text">{{ __('Record a grant made outside CaseTrack. A request alone does not qualify. Prototype assumption: a granted extension ends 90 calendar days from docketing, not 30 days from approval. Turn off to remove a mistaken grant.') }}</p>
                                @error('torture_extension_granted')<p id="extension-error" class="text-danger" role="alert">{{ $message }}</p>@enderror
                                <div class="form-floating mt-2">
                                    <textarea id="extension_note" name="extension_note" maxlength="500" placeholder=" " class="form-control ct-floating-textarea ct-floating-textarea--sm @error('extension_note') is-invalid @enderror" aria-describedby="extension-note-help @error('extension_note') extension-note-error @enderror" @error('extension_note') aria-invalid="true" @enderror>{{ old('extension_note') }}</textarea>
                                    <label for="extension_note">{{ __('External approval reference or explanatory note') }}</label>
                                </div>
                                <p id="extension-note-help" class="form-text">{{ __('Required when recording, removing or recalculating the extension, including a docket-date correction. Stored in the audit trail; do not enter case narratives here.') }}</p>
                                @error('extension_note')<p id="extension-note-error" class="text-danger" role="alert">{{ $message }}</p>@enderror
                            </fieldset>
                        @endif

                        @foreach ($dateGroups as $groupKey => $groupData)
                        <fieldset class="mb-4" id="section-{{ $groupKey }}" data-progress-section>
                            <legend class="h6 mb-3">{{ $groupData['label'] }}</legend>
                            @if ($groupKey === 'deadlines')
                                <p class="form-text mt-0 mb-3">{{ __('Default deadlines and FIR target are set automatically from Date of Docket upon intake (60th-day deadline for confirmed torture cases only). Changing Date of Docket recalculates unchanged defaults while preserving manual overrides.') }}</p>
                            @endif
                            <div class="row g-3">
                        @foreach ($groupData['fields'] as $field)
                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input id="{{ $field }}"
                                           type="date"
                                           placeholder=" "
                                           class="form-control @error($field) is-invalid @enderror"
                                           name="{{ $field }}"
                                           aria-describedby="timeline-help @error($field) {{ $field }}-error @enderror"
                                           @error($field) aria-invalid="true" @enderror
                                           value="{{ old($field, $timeline?->{$field}?->format('Y-m-d')) }}"
                                           @if ($field === 'date_of_docket') required @endif>
                                    <label for="{{ $field }}">
                                        {{ $dateFields[$field] }} ({{ $field === 'date_of_docket' ? __('required') : __('optional') }})
                                    </label>
                                    @error($field)
                                        <span id="{{ $field }}-error" class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        @endforeach
                            </div>
                        @if ($loop->last)
                        {{-- A recipient, not a date, despite the column name. --}}
                        <div class="row g-3 mt-1">
                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input id="date_submitted_to"
                                           type="text"
                                           placeholder=" "
                                           class="form-control @error('date_submitted_to') is-invalid @enderror"
                                           name="date_submitted_to"
                                           value="{{ old('date_submitted_to', $timeline?->date_submitted_to) }}">
                                    <label for="date_submitted_to">{{ __('Submitted To') }} ({{ __('optional') }})</label>
                                    @error('date_submitted_to')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>
                        @endif
                        </fieldset>
                        @endforeach

                        @if (auth()->user()->isSupervisor())
                            <fieldset class="mb-4" id="section-timeline-reason" data-progress-section>
                                <legend class="h6 mb-3">{{ __('Supervisor edit reason') }}</legend>
                                <div class="form-floating">
                                    <textarea id="reason" name="reason" placeholder=" " class="form-control ct-floating-textarea ct-floating-textarea--sm @error('reason') is-invalid @enderror" maxlength="500" required>{{ old('reason') }}</textarea>
                                    <label for="reason">{{ __('Reason for editing this timeline') }} ({{ __('required') }})</label>
                                </div>
                                <p class="form-text">{{ __('This reason is recorded in the audit trail.') }}</p>
                                @error('reason')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                            </fieldset>
                        @endif

                        <div class="sticky-action-bar">
                            <div class="sticky-action-bar__inner">
                                <span class="sticky-action-bar__status" data-sticky-form-status>{{ __('Ready to save') }}</span>
                                <div class="sticky-action-bar__actions">
                                    <a href="{{ route('cases.show', $case) }}" class="btn btn-outline-secondary">
                                        {{ __('Cancel') }}
                                    </a>
                                    <button type="submit" class="btn btn-primary">
                                        @include('partials.submit-label', ['label' => __('Save Timeline'), 'pending' => __('Saving…')])
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@php
    $editSections = [
        ['id' => 'section-identification', 'label' => __('Identification & status')],
        ['id' => 'section-incident', 'label' => __('Complexity & incident')],
        ['id' => 'section-classification', 'label' => __('Classification')],
        ['id' => 'section-people', 'label' => __('People')],
    ];
    if ($onBehalf) {
        $editSections[] = ['id' => 'section-reason', 'label' => __('Edit reason')];
    }

    $tortureValue = old('is_torture_case', $case->is_torture_case);
    $tortureUnknown = $tortureValue === null || $tortureValue === '';
    $tortureYes = (string) $tortureValue === '1' || $tortureValue === true;
    $tortureNo = in_array($tortureValue, [false, 0, '0'], true);
@endphp

@section('title', __('Edit case').' · '.$case->docket_no)

@section('content')
<div class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header"><h1 class="h5 mb-0">{{ __('Edit case') }} &mdash; <span class="docket-no">{{ $case->docket_no }}</span></h1></div>

                <div class="card-body">
                    @if (request()->query('classification') === 'unknown')
                        <p><a href="{{ route('cases.index', ['classification' => 'unknown']) }}">{{ __('Return to classification review without saving') }}</a></p>
                    @endif
                    <p><a href="{{ route('cases.timeline.edit', $case) }}">{{ __('Edit timeline dates separately') }}</a></p>
                    <form data-submit-feedback data-form-progress id="case-edit-form" method="POST" action="{{ route('cases.update', request()->query('classification') === 'unknown' ? [$case, 'classification' => 'unknown'] : $case) }}">
                        @csrf
                        @include('partials.submission-id')
                        @method('PUT')
                        <input type="hidden" name="lock_version" value="{{ old('lock_version', $case->lock_version) }}">

                        @include('partials.form-progress', [
                            'sections' => $editSections,
                            'label' => __('Edit case progress'),
                        ])

                        @error('lock_version')
                            <div class="alert alert-warning" role="alert">
                                {{ $message }}
                            </div>
                        @enderror

                        <fieldset id="section-identification" data-progress-section>
                            <legend class="h6 mb-3">{{ __('Identification and status') }}</legend>
                            <div class="mb-3">
                                <div class="form-floating">
                                    <input id="case_title" type="text" placeholder=" " class="form-control @error('case_title') is-invalid @enderror" name="case_title" value="{{ old('case_title', $case->case_title) }}" required autofocus>
                                    <label for="case_title">{{ __('Case Title') }} ({{ __('required') }})</label>
                                    @error('case_title')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="form-floating">
                                    <input id="case_type" type="text" placeholder=" " class="form-control @error('case_type') is-invalid @enderror" name="case_type" value="{{ old('case_type', $case->case_type) }}">
                                    <label for="case_type">{{ __('Case Type') }} ({{ __('optional') }})</label>
                                    @error('case_type')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="form-floating">
                                    <select id="status" class="form-select @error('status') is-invalid @enderror" name="status" required>
                                        @include('cases.partials.status-options', ['case' => $case, 'selected' => old('status', $case->status)])
                                    </select>
                                    <label for="status">{{ __('Status') }} ({{ __('required') }})</label>
                                    @error('status')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                                @can('changeClosure', $case)
                                    <div class="form-text">{{ __('To close or reopen this case, use the dedicated button on case details.') }}</div>
                                @endcan
                            </div>

                            <div class="mb-3">
                                <div class="form-floating">
                                    <input id="source_info" type="text" placeholder=" " class="form-control @error('source_info') is-invalid @enderror" name="source_info" value="{{ old('source_info', $case->source_info) }}">
                                    <label for="source_info">{{ __('Source of Information') }} ({{ __('optional') }})</label>
                                    @error('source_info')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>
                        </fieldset>

                        <fieldset id="section-incident" data-progress-section>
                            <legend class="h6 mt-4 mb-3">{{ __('Complexity and incident') }}</legend>
                            <div class="mb-3">
                                @include('cases.partials.complexity-picker', [
                                    'selected' => old('complexity_weight', $case->complexity_weight),
                                    'idPrefix' => 'edit_complexity_weight',
                                ])
                            </div>

                            <div class="mb-3">
                                <div class="form-floating">
                                    <textarea id="incident_details" placeholder=" " class="form-control ct-floating-textarea @error('incident_details') is-invalid @enderror" name="incident_details" required>{{ old('incident_details', $case->incident_details) }}</textarea>
                                    <label for="incident_details">{{ __('Incident Details') }} ({{ __('required') }})</label>
                                    @error('incident_details')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="form-floating">
                                    <textarea id="action_taken" placeholder=" " class="form-control ct-floating-textarea ct-floating-textarea--sm @error('action_taken') is-invalid @enderror" name="action_taken">{{ old('action_taken', $case->action_taken) }}</textarea>
                                    <label for="action_taken">{{ __('Specific Action Taken') }} ({{ __('optional') }})</label>
                                    @error('action_taken')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                                <div class="form-text">{{ __('Record the specific action taken by the investigator-on-case.') }}</div>
                            </div>
                        </fieldset>

                        <fieldset class="mt-4" id="section-classification" data-progress-section>
                            <legend class="h6">{{ __('Case classification') }}</legend>
                            <div role="group" aria-labelledby="edit-torture-label" aria-describedby="classification-help">
                                <span id="edit-torture-label" class="form-label d-block mb-2">{{ __('Torture case') }}</span>
                                <div class="ct-segmented ct-segmented--triple @error('is_torture_case') is-invalid @enderror">
                                    <input class="ct-segmented__input" type="radio" name="is_torture_case" id="edit_is_torture_unknown" value="" @checked($tortureUnknown)>
                                    <label class="ct-segmented__option" for="edit_is_torture_unknown">{{ __('Unknown') }}</label>

                                    <input class="ct-segmented__input" type="radio" name="is_torture_case" id="edit_is_torture_yes" value="1" @checked($tortureYes)>
                                    <label class="ct-segmented__option" for="edit_is_torture_yes">{{ __('Yes') }}</label>

                                    <input class="ct-segmented__input" type="radio" name="is_torture_case" id="edit_is_torture_no" value="0" @checked($tortureNo)>
                                    <label class="ct-segmented__option" for="edit_is_torture_no">{{ __('No') }}</label>
                                </div>
                            </div>
                            <p id="classification-help" class="form-guidance form-text">{{ __('Keep Unknown until the classification is confirmed. The 60-day deadline is evaluated only for confirmed torture cases. Clear any recorded external extension in the timeline editor before changing to No or Unknown.') }}</p>
                            @error('is_torture_case')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                        </fieldset>

                        @include('cases.partials.edit-people')

                        @if ($onBehalf)
                            <fieldset class="mt-4" id="section-reason" data-progress-section>
                                <legend class="h6 mb-3">{{ __('Edit reason') }}</legend>
                                <div class="mb-3">
                                    <div class="form-floating">
                                        <textarea id="reason" placeholder=" " class="form-control ct-floating-textarea ct-floating-textarea--sm @error('reason') is-invalid @enderror" name="reason" required>{{ old('reason') }}</textarea>
                                        <label for="reason">{{ __('Reason for editing this case') }} ({{ __('required') }})</label>
                                        @error('reason')
                                            <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                        @enderror
                                    </div>
                                    <div class="form-text">{{ __('You are not the assigned investigator on this case. State why you\'re editing it (e.g. covering leave, handover) — this is recorded in the audit trail.') }}</div>
                                </div>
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
                                        @include('partials.submit-label', ['label' => request()->query('classification') === 'unknown' ? __('Save and return to review') : __('Save Changes'), 'pending' => __('Saving…')])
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

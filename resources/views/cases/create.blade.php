@extends('layouts.app')

@php
    $blankRow = ['name' => '', 'age' => '', 'status' => '', 'sector' => ''];
    $blankComplainant = ['name' => ''];
    $victimRows = old('victims') ?: [$blankRow];
    $respondentRows = old('respondents') ?: [$blankRow];
    $complainantRows = old('complainants') ?: [$blankComplainant];

    $progressSections = [
        ['id' => 'section-intake', 'label' => __('Case details')],
        ['id' => 'section-classification', 'label' => __('Classification & assignment')],
        ['id' => 'section-victims', 'label' => __('Victims')],
        ['id' => 'section-respondents', 'label' => __('Respondents')],
    ];
@endphp

@section('title', __('Docket a case'))

@section('content')
<div class="container pb-5">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="page-heading"><h1>{{ __('Docket a case') }}</h1></div>
            <form data-submit-feedback data-form-progress id="case-create-form" method="POST" action="{{ route('cases.store') }}">
                @csrf
                @include('partials.submission-id')

                @include('partials.form-progress', [
                    'sections' => $progressSections,
                    'label' => __('Case intake progress'),
                ])

                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">
                        {{ __('Please correct the highlighted fields before docketing this case.') }}
                    </div>
                @endif

                <div class="card mb-4" id="section-intake" data-progress-section>
                    <div class="card-header"><h2 class="h5 mb-0">{{ __('Case Intake') }}</h2></div>

                    <div class="card-body">
                        <fieldset class="row g-3">
                            <legend class="h6">{{ __('Identification') }}</legend>
                            <div class="col-md-4">
                                <div class="form-floating">
                                    <input id="docket_no" type="text" placeholder=" " class="form-control @error('docket_no') is-invalid @enderror" name="docket_no" value="{{ old('docket_no') }}" required autofocus>
                                    <label for="docket_no">{{ __('Docket No.') }} ({{ __('required') }})</label>
                                    @error('docket_no')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating">
                                    <input id="date_of_docket" type="date" placeholder=" " class="form-control @error('date_of_docket') is-invalid @enderror" name="date_of_docket" value="{{ old('date_of_docket', now()->toDateString()) }}" required>
                                    <label for="date_of_docket">{{ __('Date of Docket') }} ({{ __('required') }})</label>
                                    @error('date_of_docket')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating">
                                    <input id="source_info" type="text" placeholder=" " class="form-control @error('source_info') is-invalid @enderror" name="source_info" value="{{ old('source_info') }}">
                                    <label for="source_info">{{ __('Source of Information') }} ({{ __('optional') }})</label>
                                    @error('source_info')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-md-8">
                                <div class="form-floating">
                                    <input id="case_title" type="text" placeholder=" " class="form-control @error('case_title') is-invalid @enderror" name="case_title" value="{{ old('case_title') }}" required>
                                    <label for="case_title">{{ __('Case Title') }} ({{ __('required') }})</label>
                                    @error('case_title')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="form-floating">
                                    <input id="case_type" type="text" placeholder=" " class="form-control @error('case_type') is-invalid @enderror" name="case_type" value="{{ old('case_type') }}">
                                    <label for="case_type">{{ __('Case Type') }} ({{ __('optional') }})</label>
                                    @error('case_type')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="row g-3 mt-4">
                            <legend class="h6">{{ __('Incident') }}</legend>
                            <div class="col-12">
                                <div class="form-floating">
                                    <textarea id="incident_details" placeholder=" " class="form-control ct-floating-textarea @error('incident_details') is-invalid @enderror" name="incident_details" required>{{ old('incident_details') }}</textarea>
                                    <label for="incident_details">{{ __('Incident Details') }} ({{ __('required') }})</label>
                                    @error('incident_details')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-floating">
                                    <textarea id="action_taken" placeholder=" " class="form-control ct-floating-textarea ct-floating-textarea--sm @error('action_taken') is-invalid @enderror" name="action_taken">{{ old('action_taken') }}</textarea>
                                    <label for="action_taken">{{ __('Specific Action Taken') }} ({{ __('optional') }})</label>
                                    @error('action_taken')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                                <span class="form-text">{{ __('Record the specific action taken by the investigator-on-case.') }}</span>
                            </div>
                        </fieldset>
                    </div>
                </div>

                <div class="card mb-4" id="section-classification" data-progress-section>
                    <div class="card-header"><h2 class="h5 mb-0">{{ __('Assignment and complexity') }}</h2></div>
                    <div class="card-body">
                        <fieldset class="row g-3">
                            <legend class="visually-hidden">{{ __('Assignment and complexity') }}</legend>
                            <div class="col-md-6">
                                @include('cases.partials.complexity-picker', [
                                    'selected' => old('complexity_weight'),
                                    'helpText' => __('Rate complexity from 1 (routine) to 5 (most complex). Combined with each investigator\'s active case count and rating, this drives the Workload Capacity Score used to balance assignments.'),
                                ])
                            </div>

                            <div class="col-md-6" role="group" aria-labelledby="torture-case-label">
                                <span id="torture-case-label" class="form-label d-block mb-2">{{ __('Torture Case') }} <span class="text-muted small">({{ __('required') }})</span></span>
                                <div class="ct-segmented @error('is_torture_case') is-invalid @enderror">
                                    <input class="ct-segmented__input" type="radio" name="is_torture_case" id="is_torture_case_yes" value="1" @checked(old('is_torture_case') === '1') required>
                                    <label class="ct-segmented__option" for="is_torture_case_yes">{{ __('Yes') }}</label>

                                    <input class="ct-segmented__input" type="radio" name="is_torture_case" id="is_torture_case_no" value="0" @checked(old('is_torture_case') === '0') required>
                                    <label class="ct-segmented__option" for="is_torture_case_no">{{ __('No') }}</label>
                                </div>
                                <span class="form-text d-block">{{ __('Determines whether the 60th-day RORP milestone applies. Must be identified at docketing.') }}</span>
                                @error('is_torture_case')
                                    <span class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
                                @enderror
                            </div>

                            @if ($investigators->isNotEmpty())
                                <div class="col-md-6">
                                    <div class="form-floating">
                                        <select id="investigator_id" class="form-select @error('investigator_id') is-invalid @enderror" name="investigator_id" required>
                                            @include('cases.partials.investigator-options', ['selected' => old('investigator_id')])
                                        </select>
                                        <label for="investigator_id">{{ __('Assign To') }} ({{ __('required') }})</label>
                                        @error('investigator_id')
                                            <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                        @enderror
                                    </div>
                                    <span class="form-text">{{ __('Ordered by Workload Capacity Score (least loaded first), showing each investigator\'s active case count.') }}</span>
                                </div>
                            @else
                                <div class="col-12">
                                    <p class="text-muted mb-0">
                                        {{ __('This case will be assigned to you.') }}
                                    </p>
                                    @error('investigator_id')
                                        <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                </div>
                            @endif
                        </fieldset>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h2 class="h5 mb-0">
                            {{ __('Complainants') }}
                            <span class="text-muted small">({{ __('optional') }})</span>
                        </h2>
                        <button type="button" class="btn btn-sm btn-outline-primary add-row" data-group="complainants">
                            {{ __('Add Complainant') }}
                        </button>
                    </div>

                    <div class="card-body">
                        @error('complainants')
                            <div class="alert alert-danger" role="alert">{{ $message }}</div>
                        @enderror

                        @include('partials.empty-state', [
                            'title' => __('No complainants added'),
                            'description' => __('Complainants are optional. Add one now or continue without a complainant.'),
                            'icon' => 'layers',
                            'actionLabel' => __('Add Complainant'),
                            'actionGroup' => 'complainants',
                            'emptyGroup' => 'complainants',
                            'hidden' => count($complainantRows) > 0,
                            'compact' => true,
                        ])

                        <div data-rows="complainants">
                            @foreach ($complainantRows as $index => $row)
                                @include('cases.partials.complainant-row', [
                                    'index' => $index,
                                    'row' => $row,
                                ])
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card mb-4" id="section-victims" data-progress-section data-progress-min-rows="1" data-progress-required-fields="name,status,sector">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h2 class="h5 mb-0">{{ __('Victims') }} <span class="text-muted small">({{ __('required') }})</span></h2>
                        <button type="button" class="btn btn-sm btn-outline-primary add-row" data-group="victims">
                            {{ __('Add Victim') }}
                        </button>
                    </div>

                    <div class="card-body">
                        @error('victims')
                            <div class="alert alert-danger" role="alert">{{ $message }}</div>
                        @enderror

                        @include('partials.empty-state', [
                            'title' => __('No victims listed yet'),
                            'description' => __('At least one victim is required before docketing this case.'),
                            'icon' => 'alert-triangle',
                            'actionLabel' => __('Add Victim'),
                            'actionGroup' => 'victims',
                            'emptyGroup' => 'victims',
                            'tone' => 'warning',
                            'hidden' => count($victimRows) > 0,
                            'compact' => true,
                        ])

                        <div data-rows="victims">
                            @foreach ($victimRows as $index => $row)
                                @include('cases.partials.party-row', [
                                    'group' => 'victims',
                                    'index' => $index,
                                    'row' => $row,
                                    'optional' => false,
                                ])
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="card mb-4" id="section-respondents" data-progress-section data-progress-min-rows="1" data-progress-required-fields="name">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <h2 class="h5 mb-0">{{ __('Respondents') }} <span class="text-muted small">({{ __('required') }})</span></h2>
                        <button type="button" class="btn btn-sm btn-outline-primary add-row" data-group="respondents">
                            {{ __('Add Respondent') }}
                        </button>
                    </div>

                    <div class="card-body">
                        @error('respondents')
                            <div class="alert alert-danger" role="alert">{{ $message }}</div>
                        @enderror

                        @include('partials.empty-state', [
                            'title' => __('No respondents listed yet'),
                            'description' => __('At least one respondent is required before docketing this case.'),
                            'icon' => 'alert-triangle',
                            'actionLabel' => __('Add Respondent'),
                            'actionGroup' => 'respondents',
                            'emptyGroup' => 'respondents',
                            'tone' => 'warning',
                            'hidden' => count($respondentRows) > 0,
                            'compact' => true,
                        ])

                        <div data-rows="respondents">
                            @foreach ($respondentRows as $index => $row)
                                @include('cases.partials.party-row', [
                                    'group' => 'respondents',
                                    'index' => $index,
                                    'row' => $row,
                                    'optional' => true,
                                ])
                            @endforeach
                        </div>
                    </div>
                </div>

                <p class="visually-hidden"
                   role="status"
                   data-people-feedback
                   data-added-label="{{ __('New person row added.') }}"
                   data-removed-label="{{ __('Person row removed.') }}"></p>

                <div class="sticky-action-bar">
                    <div class="sticky-action-bar__inner">
                        <span class="sticky-action-bar__status" data-sticky-form-status>{{ __('0 of 4 sections ready') }}</span>
                        <div class="sticky-action-bar__actions">
                            <a href="{{ route('cases.index') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
                            <button type="submit" class="btn btn-primary">
                                @include('partials.submit-label', ['label' => __('Docket Case'), 'pending' => __('Saving…')])
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<template id="complainants-template">
    @include('cases.partials.complainant-row', [
        'index' => '__INDEX__',
        'row' => $blankComplainant,
    ])
</template>

<template id="victims-template">
    @include('cases.partials.party-row', [
        'group' => 'victims',
        'index' => '__INDEX__',
        'row' => $blankRow,
        'optional' => false,
    ])
</template>

<template id="respondents-template">
    @include('cases.partials.party-row', [
        'group' => 'respondents',
        'index' => '__INDEX__',
        'row' => $blankRow,
        'optional' => true,
    ])
</template>
@endsection

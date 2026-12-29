@extends('layouts.app')

@section('title', __('Workload'))

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header d-flex align-items-center gap-1">
                    <h1 class="h5 mb-0">{{ __('Workload') }} &mdash; {{ Auth::user()->office_region }}</h1>
                    @include('partials.info-toggle', ['helpId' => 'workload-wcs-help', 'helpLabel' => __('How Workload Capacity Score (WCS) is calculated')])
                </div>

                <div class="card-body">
                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <div id="workload-wcs-help" class="collapse">
                        <div class="info-panel mb-3">
                            <p class="mb-0">
                                {{ __('WCS = sum of active case complexity weights × (2 − performance rating). Lower scores are suggested for the next assignment.') }}
                            </p>
                        </div>
                    </div>

                    @if ($investigators->isEmpty())
                        @if ($investigators->total() > 0)
                            @include('partials.empty-state', [
                                'title' => __('No results on this page'),
                                'description' => __('Results are available on another page.'),
                                'icon' => 'layers',
                                'actionUrl' => route('workload.index', request()->except('page')),
                                'actionLabel' => __('Return to first page'),
                            ])
                        @else
                            @include('partials.empty-state', [
                                'title' => __('No approved investigators available'),
                                'description' => __('Workload appears here for approved Investigator accounts.'),
                                'icon' => 'layers',
                                'actionUrl' => route('home'),
                                'actionLabel' => __('Dashboard'),
                            ])
                        @endif
                    @else
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                    <tr>
                                        <th>{{ __('Investigator') }}</th>
                                        <th class="text-end">{{ __('Active Cases') }}</th>
                                        <th class="text-end">{{ __('Complexity (ΣC)') }}</th>
                                        <th>{{ __('Rating (P)') }}</th>
                                        <th class="text-end">{{ __('WCS') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($investigators as $investigator)
                                        <tr>
                                            <td>
                                                <div class="investigator-cell">
                                                    @include('partials.investigator-pill', ['investigator' => $investigator])
                                                    @if ($loop->first && $investigators->currentPage() === 1)
                                                        <span class="badge bg-success">{{ __('suggested') }}</span>
                                                    @endif
                                                </div>
                                            </td>
                                            <td class="text-end">{{ $investigator->active_cases_count }}</td>
                                            <td class="text-end">{{ $investigator->active_complexity_sum ?? 0 }}</td>
                                            <td>
                                                <form data-submit-feedback data-submit-context="{{ $investigator->full_name }}" method="POST" action="{{ route('workload.update', $investigator) }}" class="d-flex gap-2 flex-nowrap">
                                                    @csrf
                                                    @include('partials.submission-id')
                                                    @method('PUT')
                                                    <input type="hidden" name="_feedback_form" value="rating-{{ $investigator->id }}">

                                                    <label for="performance_rating_{{ $investigator->id }}" class="visually-hidden">
                                                        {{ __('Performance rating for :name', ['name' => $investigator->full_name]) }}
                                                    </label>
                                                    <input id="performance_rating_{{ $investigator->id }}"
                                                           type="number" step="0.1" min="0.1" max="1.0"
                                                           class="form-control form-control-sm flex-shrink-0" style="width: 5rem;"
                                                           name="performance_rating"
                                                           @if (old('_feedback_form') === 'rating-'.$investigator->id && $errors->has('performance_rating')) aria-invalid="true" aria-describedby="rating-error-{{ $investigator->id }}" @endif
                                                           value="{{ old('_feedback_form') === 'rating-'.$investigator->id && is_scalar(old('performance_rating')) ? old('performance_rating') : number_format($investigator->performance_rating, 1) }}" required>

                                                    @if (old('_feedback_form') === 'rating-'.$investigator->id)
                                                        @error('performance_rating')<span id="rating-error-{{ $investigator->id }}" class="text-danger" role="alert">{{ $message }}</span>@enderror
                                                    @endif
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                        @include('partials.submit-label', ['label' => __('Save'), 'pending' => __('Saving…')])<span class="visually-hidden"> {{ __('rating for') }} {{ $investigator->full_name }}</span>
                                                    </button>
                                                </form>
                                            </td>
                                            <td class="text-end">{{ number_format($investigator->workloadCapacityScore(), 1) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{ $investigators->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

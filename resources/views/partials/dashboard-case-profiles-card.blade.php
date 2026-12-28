{{-- Props: $profileSummary, $periodFrom, $periodTo, $officeWide --}}
<section class="card" aria-labelledby="dashboard-profiles-heading">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="mb-0" id="dashboard-profiles-heading">{{ __('Case profiles') }}</h2>
            <p class="text-muted small mb-0">
                {{ $officeWide ? __('Office-wide') : __('My cases') }}
                &middot; {{ $periodFrom->translatedFormat('d M Y') }} &ndash; {{ $periodTo->translatedFormat('d M Y') }}
            </p>
        </div>
        <span class="badge {{ $profileSummary['ready'] ? 'badge-soft-blue' : 'badge-soft-slate' }}">
            {{ $profileSummary['ready'] ? __('Ready') : __('Below threshold') }}
        </span>
    </div>

    <div class="card-body">
        <p class="dashboard-profile-count mb-1">
            {{ number_format($profileSummary['eligible']) }}
            <span class="dashboard-profile-count__unit">{{ __('eligible YTD FIR submissions') }}</span>
        </p>

        <p class="text-muted small mb-3">
            @if ($profileSummary['ready'])
                {{ __('Enough eligible FIR submissions (:period) to inspect retrospective Case profiles and complexity summaries.', [
                    'period' => $periodFrom->translatedFormat('d M Y').' – '.$periodTo->translatedFormat('d M Y'),
                ]) }}
            @else
                {{ __('At least :min eligible FIR submissions are needed for K-means profiles (:current of :min recorded YTD). The By complexity (1–5) breakdown remains available.', [
                    'min' => $profileSummary['min_eligible'],
                    'current' => number_format($profileSummary['eligible']),
                ]) }}
            @endif
        </p>

        @if ($profileSummary['excluded'] > 0)
            <p class="text-muted small mb-3">
                {{ trans_choice(
                    '{1} :n YTD FIR submission is excluded due to a missing or invalid docket date or complexity.|[2,*] :n YTD FIR submissions are excluded due to missing or invalid docket dates or complexity.',
                    $profileSummary['excluded'],
                    ['n' => number_format($profileSummary['excluded'])]
                ) }}
            </p>
        @endif

        <p class="text-muted small mb-3">
            {{ __('Read-only retrospective report. Grouping does not affect assignments, deadlines, or case status.') }}
        </p>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('reports.case-profiles') }}" class="btn btn-sm btn-outline-primary">
                {{ __('Open Case profiles') }}
            </a>
            <a href="{{ route('reports.case-profiles', ['view' => 'complexity']) }}" class="btn btn-sm btn-outline-secondary">
                {{ __('By complexity') }}
            </a>
        </div>
    </div>
</section>

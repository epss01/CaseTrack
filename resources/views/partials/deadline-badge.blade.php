{{-- Props: $status (CaseDeadlineService::STATUS_*) --}}
@php
    use App\Services\CaseDeadlineService;

    [$deadlineBadgeClass, $deadlineBadgeLabel] = match ($status) {
        CaseDeadlineService::STATUS_OVERDUE => ['badge-soft-red', __('Overdue')],
        CaseDeadlineService::STATUS_DUE_SOON => ['badge-soft-amber', __('Due soon')],
        CaseDeadlineService::STATUS_SUBMITTED => ['badge-soft-slate', __('Submitted')],
        default => ['badge-soft-blue', __('On track')],
    };
@endphp

@php
    $deadlineIcon = match ($status) {
        CaseDeadlineService::STATUS_OVERDUE => 'square',
        CaseDeadlineService::STATUS_DUE_SOON => 'alert-triangle',
        CaseDeadlineService::STATUS_SUBMITTED => 'check-circle',
        default => 'circle',
    };
@endphp

<span class="badge deadline-badge {{ $deadlineBadgeClass }}">@include('partials.icon', ['name' => $deadlineIcon]) {{ $deadlineBadgeLabel }}</span>

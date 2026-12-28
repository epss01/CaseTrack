{{-- Props: $status --}}
@php
    $ramp = ['#1d4ed8', '#0f766e', '#6d28d9', '#475569'];

    $colour = \App\Models\CaseModel::STATUS_COLOURS[$status]
        ?? $ramp[crc32($status) % count($ramp)];

    $variant = match ($status) {
        \App\Models\CaseModel::STATUS_DOCKETED => 'docketed',
        \App\Models\CaseModel::STATUS_UNDER_INVESTIGATION => 'under-investigation',
        \App\Models\CaseModel::STATUS_FOR_REVIEW => 'for-review',
        \App\Models\CaseModel::STATUS_CLOSED => 'closed',
        default => 'docketed',
    };
@endphp
<span class="badge case-status-badge case-status-badge--{{ $variant }}"><span class="case-status-badge__dot" style="background-color: {{ $colour }};" aria-hidden="true"></span>{{ $status }}</span>

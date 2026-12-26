{{-- Props: $counts, $total --}}
@php
    use App\Models\CaseModel;

    $ramp = ['#1d4ed8', '#3b82f6', '#93c5fd', '#1e3a8a'];

    $fixed = CaseModel::STATUS_COLOURS;

    $colourFor = fn (string $status) => $fixed[$status]
        ?? $ramp[crc32($status) % count($ramp)];

    $order = array_flip(array_keys($fixed));

    $counts = $counts->sortBy(fn ($count, $status) => $order[$status] ?? PHP_INT_MAX);
@endphp

<div class="progress-stacked mb-3" style="height: .5rem;" aria-hidden="true">
    @foreach ($counts as $status => $count)
        <div class="progress" style="width: {{ round($count / max($total, 1) * 100, 2) }}%; height: .5rem;">
            <div class="progress-bar" style="background-color: {{ $colourFor($status) }};"></div>
        </div>
    @endforeach
</div>

<ul class="list-inline mb-0 small">
    @foreach ($counts as $status => $count)
        <li class="list-inline-item me-4">
            <span class="legend-dot" style="background-color: {{ $colourFor($status) }};" aria-hidden="true"></span>
            {{ $status }} <strong>{{ $count }}</strong>
        </li>
    @endforeach
</ul>

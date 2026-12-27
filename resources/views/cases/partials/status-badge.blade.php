{{-- Props: $status --}}
@php
    $ramp = ['#1d4ed8', '#3b82f6', '#93c5fd', '#1e3a8a'];

    $colour = \App\Models\CaseModel::STATUS_COLOURS[$status]
        ?? $ramp[crc32($status) % count($ramp)];
@endphp
<span class="badge {{ $status === \App\Models\CaseModel::STATUS_CLOSED ? 'badge-soft-slate' : 'badge-soft-blue' }}" style="background-color: {{ $colour }}1a; border: 1px solid {{ $colour }}66;">{{ $status }}</span>

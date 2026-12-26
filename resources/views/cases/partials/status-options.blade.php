{{-- Props: $case, $selected --}}
@php
    $options = \App\Models\CaseModel::STATUS_COLOURS;

    $options = $case->status === \App\Models\CaseModel::STATUS_CLOSED
        ? [\App\Models\CaseModel::STATUS_CLOSED => $options[\App\Models\CaseModel::STATUS_CLOSED]]
        : array_diff_key($options, [\App\Models\CaseModel::STATUS_CLOSED => true]);
@endphp
@foreach ($options as $status => $colour)
    <option value="{{ $status }}" @selected($selected === $status)>{{ $status }}</option>
@endforeach

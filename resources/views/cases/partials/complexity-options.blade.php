{{-- Props: $selected --}}
<option value="">{{ __('Select a weight') }}</option>
@foreach ([1 => __('1 — Straightforward'), 2 => '2', 3 => __('3 — Moderate'), 4 => '4', 5 => __('5 — Highly complex')] as $weight => $label)
    <option value="{{ $weight }}" @selected((string) $selected === (string) $weight)>{{ $label }}</option>
@endforeach

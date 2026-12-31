{{-- Props: $investigators (ordered by WCS ascending, with active_cases_count), $selected --}}
<option value="">{{ __('Select an investigator') }}</option>
@foreach ($investigators as $investigator)
    @php $activeCases = (int) ($investigator->active_cases_count ?? 0); @endphp
    <option value="{{ $investigator->id }}" @selected($selected == $investigator->id)>
        {{ $investigator->full_name }}
        &mdash; {{ trans_choice('{1} :count active case|[0,*] :count active cases', $activeCases, ['count' => $activeCases]) }}
        &middot; {{ __('WCS') }} {{ number_format($investigator->workloadCapacityScore(), 1) }}
        @if ($loop->first) ({{ __('suggested') }}) @endif
    </option>
@endforeach

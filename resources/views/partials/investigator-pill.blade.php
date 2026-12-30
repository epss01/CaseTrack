{{-- Props: $investigator (?\App\Models\User), optional $prefixLabel (bool), $class (string) --}}
@php
    $prefixLabel = (bool) ($prefixLabel ?? false);
    $pillClass = $class ?? '';
@endphp
<span @class(['investigator-pill', 'investigator-pill--unassigned' => ! $investigator, $pillClass => $pillClass !== ''])
      @if ($investigator) title="{{ $prefixLabel ? __('Investigator: :name', ['name' => $investigator->full_name]) : $investigator->full_name }}" @endif>
    @if ($investigator)
        <span class="investigator-pill__avatar investigator-pill__avatar--{{ ((int) $investigator->id) % 6 }}" aria-hidden="true">{{ $investigator->initials }}</span>
        <span class="investigator-pill__name">
            @if ($prefixLabel)<span class="visually-hidden">{{ __('Investigator') }}: </span>@endif{{ $investigator->full_name }}
        </span>
    @else
        <span class="investigator-pill__name text-muted">
            @if ($prefixLabel)<span class="visually-hidden">{{ __('Investigator') }}: </span>@endif{{ __('Unassigned') }}
        </span>
    @endif
</span>

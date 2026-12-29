{{-- Props: $id, $sourceId, $confirmId (optional), $visible (optional) --}}
@php
    $isVisible = (bool) ($visible ?? false);
@endphp
<div id="{{ $id }}"
     class="ct-password-checklist {{ $isVisible ? 'is-visible' : '' }}"
     data-password-checklist
     data-password-source="{{ $sourceId }}"
     @if (! empty($confirmId)) data-password-confirm="{{ $confirmId }}" @endif
     data-initially-visible="{{ $isVisible ? 'true' : 'false' }}"
     @unless ($isVisible) hidden @endunless>
    <div class="ct-password-checklist__header">
        <span class="ct-password-checklist__title">{{ __('Password requirements') }}</span>
        <span class="ct-password-checklist__summary" data-password-summary aria-live="polite">{{ __('0 of 5 requirements met') }}</span>
    </div>
    <div class="ct-password-checklist__track" aria-hidden="true">
        <span class="ct-password-checklist__fill" data-password-meter data-state="idle"></span>
    </div>
    <ul class="ct-password-checklist__list">
        <li class="ct-password-checklist__item" data-password-rule="length">
            <span class="ct-password-checklist__dot" aria-hidden="true"></span>
            <span>{{ __('At least 8 characters') }}</span>
        </li>
        <li class="ct-password-checklist__item" data-password-rule="letter">
            <span class="ct-password-checklist__dot" aria-hidden="true"></span>
            <span>{{ __('At least one letter (A–Z, a–z)') }}</span>
        </li>
        <li class="ct-password-checklist__item" data-password-rule="number">
            <span class="ct-password-checklist__dot" aria-hidden="true"></span>
            <span>{{ __('At least one number (0–9)') }}</span>
        </li>
        <li class="ct-password-checklist__item" data-password-rule="symbol">
            <span class="ct-password-checklist__dot" aria-hidden="true"></span>
            <span>{{ __('At least one symbol (!@#$…)') }}</span>
        </li>
        <li class="ct-password-checklist__item" data-password-rule="match">
            <span class="ct-password-checklist__dot" aria-hidden="true"></span>
            <span>{{ __('Matches confirmation password') }}</span>
        </li>
    </ul>
</div>

{{-- Props: $selected, $idPrefix (optional), $helpText (optional) --}}
@php
    $prefix = $idPrefix ?? 'complexity_weight';
    $selectedInt = is_numeric($selected) && (int) $selected >= 1 && (int) $selected <= 5 ? (int) $selected : null;
    $anchors = [
        1 => __('Straightforward'),
        3 => __('Moderate'),
        5 => __('Highly complex'),
    ];
    $readoutFor = static fn (?int $value): string => match ($value) {
        null => __('Not selected'),
        1 => __('1 of 5 · Straightforward'),
        3 => __('3 of 5 · Moderate'),
        5 => __('5 of 5 · Highly complex'),
        default => __(':n of 5', ['n' => $value]),
    };
    $describedBy = [];
    if (! empty($helpText)) {
        $describedBy[] = $prefix.'_help';
    }
    if ($errors->has('complexity_weight')) {
        $describedBy[] = $prefix.'_error';
    }
@endphp

<div class="ct-complexity"
     data-complexity-picker
     data-selected-weight="{{ $selectedInt ?? '' }}"
     data-preview-weight="">
    <div class="ct-complexity__header">
        <span id="{{ $prefix }}_label" class="form-label mb-0">
            {{ __('Complexity Weight') }} <span class="text-muted small">({{ __('required') }})</span>
        </span>
        <span class="ct-complexity__readout {{ $selectedInt ? 'is-selected' : '' }}"
              data-complexity-readout
              aria-live="polite">{{ $readoutFor($selectedInt) }}</span>
    </div>

    <div class="ct-complexity__bars @error('complexity_weight') is-invalid @enderror"
         role="radiogroup"
         aria-labelledby="{{ $prefix }}_label"
         @if ($describedBy !== []) aria-describedby="{{ implode(' ', $describedBy) }}" @endif
         @error('complexity_weight') aria-invalid="true" @enderror>
        @for ($level = 1; $level <= 5; $level++)
            @php
                $anchor = $anchors[$level] ?? null;
                $srText = $anchor
                    ? __(':n of 5 — :label', ['n' => $level, 'label' => $anchor])
                    : __(':n of 5', ['n' => $level]);
            @endphp
            <input class="ct-complexity__input"
                   type="radio"
                   name="complexity_weight"
                   id="{{ $prefix }}_{{ $level }}"
                   value="{{ $level }}"
                   data-complexity-input
                   data-readout="{{ $readoutFor($level) }}"
                   @checked($selectedInt === $level)
                   required>
            <label class="ct-complexity__bar ct-complexity__bar--{{ $level }}"
                   for="{{ $prefix }}_{{ $level }}"
                   data-complexity-bar="{{ $level }}"
                   data-readout="{{ $readoutFor($level) }}">
                <span class="ct-complexity__num" aria-hidden="true">{{ $level }}</span>
                <span class="visually-hidden">{{ $srText }}</span>
            </label>
        @endfor
    </div>

    <div class="ct-complexity__anchors" aria-hidden="true">
        <span class="ct-complexity__anchor ct-complexity__anchor--start">{{ __('Straightforward') }}</span>
        <span class="ct-complexity__anchor ct-complexity__anchor--mid">{{ __('Moderate') }}</span>
        <span class="ct-complexity__anchor ct-complexity__anchor--end">{{ __('Highly complex') }}</span>
    </div>

    @if (! empty($helpText))
        <span id="{{ $prefix }}_help" class="form-text d-block">{{ $helpText }}</span>
    @endif

    @error('complexity_weight')
        <span id="{{ $prefix }}_error" class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
    @enderror
</div>

{{-- Props: $title, $description (optional), $icon (optional), $headingTag (optional), $actionUrl (optional), $actionLabel (optional), $actionClass (optional), $actionGroup (optional), $compact (optional), $tone (optional), $emptyGroup (optional), $hidden (optional) --}}
@php
    $isCompact = (bool) ($compact ?? false);
    $isHidden = (bool) ($hidden ?? false);
    $toneClass = ($tone ?? 'neutral') === 'warning' ? 'ct-empty-state--warning' : '';
    $tag = in_array($headingTag ?? 'p', ['p', 'h2', 'h3', 'h4'], true) ? ($headingTag ?? 'p') : 'p';
@endphp
<div class="ct-empty-state {{ $isCompact ? 'ct-empty-state--compact' : '' }} {{ $toneClass }} {{ $isHidden ? '' : 'is-visible' }}"
     @if (! empty($emptyGroup)) data-empty-group="{{ $emptyGroup }}" @endif
     @if ($isHidden) hidden @endif>
    <div class="ct-empty-state__icon" aria-hidden="true">
        @include('partials.icon', ['name' => $icon ?? 'layers', 'width' => '22', 'height' => '22'])
    </div>
    <div class="ct-empty-state__body">
        <{{ $tag }} class="ct-empty-state__title">{{ $title }}</{{ $tag }}>
        @if (! empty($description))
            <p class="ct-empty-state__description">{{ $description }}</p>
        @endif
        @if (! empty($actionLabel) && ! empty($actionGroup))
            <div class="ct-empty-state__actions">
                <button type="button" class="{{ $actionClass ?? 'btn btn-sm btn-outline-primary add-row' }}" data-group="{{ $actionGroup }}">
                    {{ $actionLabel }}
                </button>
            </div>
        @elseif (! empty($actionLabel) && ! empty($actionUrl))
            <div class="ct-empty-state__actions">
                <a href="{{ $actionUrl }}" class="{{ $actionClass ?? 'btn btn-sm btn-outline-primary' }}">
                    {{ $actionLabel }}
                </a>
            </div>
        @endif
    </div>
</div>

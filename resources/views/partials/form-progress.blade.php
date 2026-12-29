{{-- Props: $sections (list of ['id' => string, 'label' => string]), $label (optional) --}}
<nav class="ct-form-progress"
     data-form-progress-bar
     aria-label="{{ $label ?? __('Form section progress') }}">
    <div class="ct-form-progress__top">
        <span class="ct-form-progress__label">{{ __('Progress') }}</span>
        <span class="ct-form-progress__summary" data-progress-summary aria-live="polite">
            {{ __('0 of :total sections ready', ['total' => count($sections)]) }}
        </span>
    </div>
    <div class="ct-form-progress__track" aria-hidden="true">
        <span class="ct-form-progress__fill" data-progress-fill style="width: 0%;"></span>
    </div>
    <ol class="ct-form-progress__steps">
        @foreach ($sections as $idx => $section)
            <li class="ct-form-progress__step">
                <a href="#{{ $section['id'] }}"
                   class="ct-form-progress__link {{ $loop->first ? 'is-active' : '' }}"
                   @if ($loop->first) aria-current="location" @endif
                   data-progress-link="{{ $section['id'] }}">
                    <span class="ct-form-progress__num" aria-hidden="true">{{ $idx + 1 }}</span>
                    <span class="ct-form-progress__text">{{ $section['label'] }}</span>
                    <span class="visually-hidden" data-progress-sr-state></span>
                </a>
            </li>
        @endforeach
    </ol>
</nav>

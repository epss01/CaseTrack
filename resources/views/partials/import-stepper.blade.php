{{-- Props: $step (1|2|3) --}}
@php
    $steps = [
        1 => ['label' => __('Upload file'), 'hint' => __('CSV or XLSX')],
        2 => ['label' => __('Preview & verify'), 'hint' => __('Review ready and rejected rows')],
        3 => ['label' => __('Import cases'), 'hint' => __('Write approved records')],
    ];
    $currentStep = (int) ($step ?? 1);
@endphp
<nav class="ct-stepper mb-4" aria-label="{{ __('Bulk import progress') }}">
    <ol class="ct-stepper__list">
        @foreach ($steps as $number => $meta)
            @php
                $isCompleted = $number < $currentStep;
                $isCurrent = $number === $currentStep;
            @endphp
            <li class="ct-stepper__item {{ $isCompleted ? 'is-completed' : '' }} {{ $isCurrent ? 'is-current' : '' }}"
                @if ($isCurrent) aria-current="step" @endif>
                <span class="ct-stepper__badge" aria-hidden="true">
                    @if ($isCompleted)
                        @include('partials.icon', ['name' => 'check-circle', 'width' => '16', 'height' => '16'])
                    @else
                        {{ $number }}
                    @endif
                </span>
                <span class="ct-stepper__content">
                    <span class="ct-stepper__label">
                        @if ($isCompleted)
                            <span class="visually-hidden">{{ __('Completed:') }} </span>
                        @endif
                        {{ $meta['label'] }}
                    </span>
                    <span class="ct-stepper__hint">{{ $meta['hint'] }}</span>
                </span>
            </li>
        @endforeach
    </ol>
</nav>

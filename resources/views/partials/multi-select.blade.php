{{-- Props: $id, $name, $label, $placeholder (optional), $options (assoc array value => label), $selected (array), $errorKey (optional) --}}
@php
    $selectedValues = \App\Support\MultiValueFilter::strings($selected ?? null);
    $errKey = $errorKey ?? $name;
    $hasError = $errors->has($errKey) || $errors->has($errKey.'.*');
    $selectedLabels = [];
    foreach ($selectedValues as $val) {
        if (array_key_exists($val, $options)) {
            $selectedLabels[$val] = $options[$val];
        }
    }
@endphp
<div class="ct-multiselect" data-multiselect data-placeholder="{{ $placeholder ?? __('All') }}">
    <label class="form-label" id="{{ $id }}-label" for="{{ $id }}-trigger">{{ $label }}</label>
    <div class="dropdown">
        <button id="{{ $id }}-trigger"
                type="button"
                class="form-select ct-multiselect__trigger text-start @if ($hasError) is-invalid @endif"
                data-bs-toggle="dropdown"
                data-bs-auto-close="outside"
                aria-expanded="false"
                aria-labelledby="{{ $id }}-label {{ $id }}-trigger"
                @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
                data-multiselect-trigger>
            <span class="ct-multiselect__summary" data-multiselect-summary>
                @if (count($selectedLabels) === 0)
                    {{ $placeholder ?? __('All') }}
                @elseif (count($selectedLabels) === 1)
                    {{ array_values($selectedLabels)[0] }}
                @else
                    {{ __(':count selected', ['count' => count($selectedLabels)]) }}
                @endif
            </span>
        </button>

        <div class="dropdown-menu ct-multiselect__menu" role="group" aria-labelledby="{{ $id }}-label">
            <div class="ct-multiselect__options">
                @foreach ($options as $optionValue => $optionLabel)
                    @php
                        $optId = $id.'_opt_'.$loop->index;
                        $isChecked = in_array((string) $optionValue, $selectedValues, true);
                    @endphp
                    <label class="ct-multiselect__option" for="{{ $optId }}">
                        <input id="{{ $optId }}"
                               class="form-check-input"
                               type="checkbox"
                               name="{{ $name }}[]"
                               value="{{ $optionValue }}"
                               data-multiselect-option
                               data-option-label="{{ $optionLabel }}"
                               @checked($isChecked)>
                        <span>{{ $optionLabel }}</span>
                    </label>
                @endforeach
            </div>
            <div class="ct-multiselect__footer">
                <button type="button" class="btn btn-link btn-sm p-0" data-multiselect-clear>{{ __('Clear') }}</button>
            </div>
        </div>
    </div>

    <div class="ct-chip-stack" role="list" data-multiselect-chips aria-label="{{ __('Selected :label', ['label' => strtolower($label)]) }}" @if (count($selectedLabels) === 0) hidden @endif>
        @foreach ($selectedLabels as $chipVal => $chipLabel)
            <span class="ct-chip" role="listitem" data-chip-value="{{ $chipVal }}">
                <span class="ct-chip__text">{{ $chipLabel }}</span>
                <button type="button"
                        class="ct-chip__remove"
                        data-chip-remove="{{ $chipVal }}"
                        aria-label="{{ __('Remove :value', ['value' => $chipLabel]) }}">
                    @include('partials.icon', ['name' => 'x', 'width' => '12', 'height' => '12'])
                </button>
            </span>
        @endforeach
    </div>

    @if ($errors->has($errKey))
        <span id="{{ $id }}-error" class="invalid-feedback d-block" role="alert">{{ $errors->first($errKey) }}</span>
    @elseif ($errors->has($errKey.'.*'))
        <span id="{{ $id }}-error" class="invalid-feedback d-block" role="alert">{{ $errors->first($errKey.'.*') }}</span>
    @endif
</div>

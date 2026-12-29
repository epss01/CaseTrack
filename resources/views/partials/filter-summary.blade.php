{{-- Props: $activeFilters (optional assoc array), $activeChips (optional list of ['label','value','removeUrl']), $clearUrl (optional), $summaryTarget (optional) --}}
@php
    $chips = $activeChips ?? [];
    if ($chips === [] && ! empty($activeFilters ?? [])) {
        foreach ($activeFilters as $label => $value) {
            $chips[] = ['label' => $label, 'value' => $value, 'removeUrl' => null];
        }
    }
@endphp

@if (count($chips))
    <div class="filter-summary d-flex flex-wrap align-items-center gap-2" data-filter-summary
         @if ($summaryTarget ?? null) id="{{ $summaryTarget }}" @endif @if ($errors->any()) hidden @endif>
        <span class="badge badge-soft-blue">{{ trans_choice('{1} :count active filter|[0,*] :count active filters', count($chips)) }}</span>
        <div class="ct-chip-stack ct-chip-stack--inline" role="list" aria-label="{{ __('Active filters') }}">
            @foreach ($chips as $chip)
                <span class="ct-chip ct-chip--summary" role="listitem">
                    <span class="ct-chip__text">{{ $chip['label'] }}: {{ $chip['value'] }}</span>
                    @if (! empty($chip['removeUrl']))
                        <a href="{{ $chip['removeUrl'] }}"
                           class="ct-chip__remove"
                           aria-label="{{ __('Remove :label: :value', ['label' => $chip['label'], 'value' => $chip['value']]) }}">
                            @include('partials.icon', ['name' => 'x', 'width' => '12', 'height' => '12'])
                        </a>
                    @endif
                </span>
            @endforeach
        </div>
        @if ($clearUrl ?? null)
            <a class="btn btn-sm btn-outline-secondary" href="{{ $clearUrl }}">{{ __('Clear filters') }}</a>
        @endif
    </div>
@endif

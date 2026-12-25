@if ($summaryOnly ?? false)
    @include('partials.filter-summary')
@else
<div class="filter-controls d-flex flex-wrap align-items-center gap-2" data-filter-controls>
    <button type="button" class="btn btn-outline-primary icon-control"
            data-bs-toggle="collapse" data-bs-target="#{{ $panelId }}"
            aria-controls="{{ $panelId }}" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}"
            aria-label="{{ $errors->any() ? __('Hide filters') : __('Show filters') }}"
            title="{{ $errors->any() ? __('Hide filters') : __('Show filters') }}"
            data-filter-toggle data-show-label="{{ __('Show filters') }}" data-hide-label="{{ __('Hide filters') }}"
            @if ($summaryTarget ?? null) data-filter-summary-target="{{ $summaryTarget }}" @endif>
        @include('partials.icon', ['name' => 'filter'])
    </button>
    @unless ($summaryTarget ?? null)
        @include('partials.filter-summary')
    @endunless
</div>
@endif

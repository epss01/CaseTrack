@if (count($activeFilters))
    <div class="filter-summary d-flex flex-wrap align-items-center gap-2" data-filter-summary
         @if ($summaryTarget ?? null) id="{{ $summaryTarget }}" @endif @if ($errors->any()) hidden @endif>
        <span class="badge badge-soft-blue">{{ trans_choice('{1} :count active filter|[0,*] :count active filters', count($activeFilters)) }}</span>
        <span class="small">{{ collect($activeFilters)->map(fn ($value, $label) => $label.': '.$value)->implode(' · ') }}</span>
        @if ($clearUrl ?? null)
            <a class="btn btn-outline-secondary" href="{{ $clearUrl }}">{{ __('Clear filters') }}</a>
        @endif
    </div>
@endif

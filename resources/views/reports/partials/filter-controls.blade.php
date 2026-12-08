@php
    $activeFilters = [];
    foreach (['from' => __('From'), 'to' => __('To'), 'investigator_id' => __('Investigator'), 'status' => __('Status')] as $key => $label) {
        if (isset($filters[$key]) && (string) $filters[$key] !== (string) ($filterDefaults[$key] ?? '')) {
            $activeFilters[$label] = $key === 'investigator_id'
                ? ($investigators->firstWhere('id', $filters[$key])?->full_name ?? __('Selected investigator'))
                : $filters[$key];
        }
    }
@endphp
@include('partials.filter-controls', ['activeFilters' => $activeFilters])

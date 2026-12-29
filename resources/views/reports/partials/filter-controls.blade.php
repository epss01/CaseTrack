{{-- Props: $filters, $investigators, $panelId, $filterDefaults (optional), $clearUrl (optional), $summaryTarget (optional), $summaryOnly (optional) --}}
@php
    $activeChips = [];
    $currentRoute = request()->route()?->getName();
    $safeQuery = [];

    foreach (['from', 'to'] as $dateKey) {
        if (isset($filters[$dateKey]) && (string) $filters[$dateKey] !== (string) ($filterDefaults[$dateKey] ?? '')) {
            $safeQuery[$dateKey] = (string) $filters[$dateKey];
        }
    }
    $activeInvestigators = \App\Support\MultiValueFilter::positiveInts($filters['investigator_id'] ?? []);
    if ($activeInvestigators !== []) {
        $safeQuery['investigator_id'] = \App\Support\MultiValueFilter::collapse($activeInvestigators);
    }
    $activeStatuses = \App\Support\MultiValueFilter::strings($filters['status'] ?? []);
    if ($activeStatuses !== []) {
        $safeQuery['status'] = \App\Support\MultiValueFilter::collapse($activeStatuses);
    }
    if (request()->query('view') === 'complexity') {
        $safeQuery['view'] = 'complexity';
    }

    foreach (['from' => __('From'), 'to' => __('To')] as $key => $label) {
        if (isset($safeQuery[$key])) {
            $removeQuery = \App\Support\MultiValueFilter::withoutValue($safeQuery, $key);
            $activeChips[] = [
                'label' => $label,
                'value' => $safeQuery[$key],
                'removeUrl' => $currentRoute ? route($currentRoute, $removeQuery) : null,
            ];
        }
    }

    foreach ($activeInvestigators as $invId) {
        $removeQuery = \App\Support\MultiValueFilter::withoutValue($safeQuery, 'investigator_id', (string) $invId);
        $activeChips[] = [
            'label' => __('Investigator'),
            'value' => $investigators->firstWhere('id', $invId)?->full_name ?? __('Selected investigator'),
            'removeUrl' => $currentRoute ? route($currentRoute, $removeQuery) : null,
        ];
    }

    foreach ($activeStatuses as $statusValue) {
        $removeQuery = \App\Support\MultiValueFilter::withoutValue($safeQuery, 'status', $statusValue);
        $activeChips[] = [
            'label' => __('Status'),
            'value' => __($statusValue),
            'removeUrl' => $currentRoute ? route($currentRoute, $removeQuery) : null,
        ];
    }
@endphp
@include('partials.filter-controls', ['activeChips' => $activeChips, 'activeFilters' => []])

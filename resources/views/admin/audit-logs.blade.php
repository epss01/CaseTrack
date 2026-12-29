@extends('layouts.app')

@section('title', __('Audit Log'))

@php
    $userOptions = $users->mapWithKeys(fn ($candidate) => [(string) $candidate->id => $candidate->full_name])->all();
    $actionOptions = collect($actions)->mapWithKeys(fn ($act) => [$act => $act])->all();
    $selectedUsers = \App\Support\MultiValueFilter::positiveInts(old('user_id', $filters['user_id'] ?? []));
    $selectedActions = \App\Support\MultiValueFilter::strings(old('action', $filters['action'] ?? []));

    $activeUserIds = \App\Support\MultiValueFilter::positiveInts($filters['user_id'] ?? []);
    $activeActions = \App\Support\MultiValueFilter::strings($filters['action'] ?? []);
    $auditQuery = array_filter([
        'user_id' => \App\Support\MultiValueFilter::collapse($activeUserIds),
        'action' => \App\Support\MultiValueFilter::collapse($activeActions),
        'from' => $filters['from'] ?? null,
        'to' => $filters['to'] ?? null,
    ], static fn ($v) => $v !== null);
    $auditChips = [];
    foreach ($activeUserIds as $uid) {
        $auditChips[] = [
            'label' => __('Actor'),
            'value' => $users->firstWhere('id', $uid)?->full_name ?? __('User #').$uid,
            'removeUrl' => route('admin.audit-logs.index', \App\Support\MultiValueFilter::withoutValue($auditQuery, 'user_id', (string) $uid)),
        ];
    }
    foreach ($activeActions as $actVal) {
        $auditChips[] = [
            'label' => __('Action'),
            'value' => $actVal,
            'removeUrl' => route('admin.audit-logs.index', \App\Support\MultiValueFilter::withoutValue($auditQuery, 'action', $actVal)),
        ];
    }
    foreach (['from' => __('From'), 'to' => __('To')] as $dKey => $dLabel) {
        if (! empty($filters[$dKey])) {
            $auditChips[] = [
                'label' => $dLabel,
                'value' => $filters[$dKey],
                'removeUrl' => route('admin.audit-logs.index', \App\Support\MultiValueFilter::withoutValue($auditQuery, $dKey)),
            ];
        }
    }
@endphp

@section('content')
<div class="container-fluid container-wide">
    <div class="row justify-content-center">
        <div class="col-12">
            <div class="page-heading"><h1>{{ __('Audit Log') }}</h1></div>
            <div class="card filter-panel mb-4">
                <div class="card-body">
                    <form data-submit-feedback method="GET" action="{{ route('admin.audit-logs.index') }}">
                        <div class="filter-fields">
                            <div class="filter-field">
                                @include('partials.multi-select', [
                                    'id' => 'audit-user',
                                    'name' => 'user_id',
                                    'label' => __('Acting user'),
                                    'placeholder' => __('Any user'),
                                    'options' => $userOptions,
                                    'selected' => $selectedUsers,
                                ])
                            </div>

                            <div class="filter-field">
                                @include('partials.multi-select', [
                                    'id' => 'audit-action',
                                    'name' => 'action',
                                    'label' => __('Action'),
                                    'placeholder' => __('Any action'),
                                    'options' => $actionOptions,
                                    'selected' => $selectedActions,
                                ])
                            </div>

                            <div class="filter-field">
                                <label for="from" class="form-label">{{ __('From') }}</label>
                                <input type="date" class="form-control @error('from') is-invalid @enderror"
                                       id="from" name="from" value="{{ old('from', $filters['from'] ?? '') }}">
                                @error('from')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-field">
                                <label for="to" class="form-label">{{ __('To') }}</label>
                                <input type="date" class="form-control @error('to') is-invalid @enderror"
                                       id="to" name="to" value="{{ old('to', $filters['to'] ?? '') }}">
                                @error('to')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-actions">
                                @if ($auditChips !== [])
                                    <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-outline-secondary">{{ __('Clear filters') }}</a>
                                @endif
                                <button type="submit" class="btn btn-primary">
                                    @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                                </button>
                            </div>
                        </div>
                    </form>

                    @if ($auditChips !== [])
                        <div class="mt-3 pt-2 border-top">
                            @include('partials.filter-summary', [
                                'activeChips' => $auditChips,
                                'activeFilters' => [],
                                'clearUrl' => route('admin.audit-logs.index'),
                            ])
                        </div>
                    @endif
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    {{ __('Audit Log') }}
                </div>

                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table align-middle table-data">
                            <caption class="visually-hidden">{{ __('Recorded actions, acting users, target accounts, and timestamps.') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ __('Timestamp') }}</th>
                                    <th scope="col" class="col-title">{{ __('Actor') }}</th>
                                    <th scope="col">{{ __('Action') }}</th>
                                    <th scope="col" class="col-title">{{ __('Target') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    <tr>
                                        <td class="text-nowrap font-monospace">{{ $log->timestamp->format('Y-m-d H:i:s') }}</td>
                                        <td class="col-title">{{ $log->user?->full_name ?? __('(deleted user)') }}</td>
                                        <td><code>{{ $log->action_performed }}</code></td>
                                        <td class="col-title">{{ $log->targetUser?->full_name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4">
                                            @if ($logs->total() > 0)
                                                @include('partials.empty-state', [
                                                    'title' => __('No results on this page'),
                                                    'description' => __('Results are available on another page.'),
                                                    'icon' => 'layers',
                                                    'actionUrl' => route('admin.audit-logs.index', $filters),
                                                    'actionLabel' => __('Return to first page'),
                                                    'compact' => true,
                                                ])
                                            @elseif ($filters)
                                                @include('partials.empty-state', [
                                                    'title' => __('No audit entries match these filters'),
                                                    'description' => __('Remove a filter chip or clear all filters to view earlier entries.'),
                                                    'icon' => 'filter',
                                                    'actionUrl' => route('admin.audit-logs.index'),
                                                    'actionLabel' => __('Clear filters'),
                                                    'compact' => true,
                                                ])
                                            @else
                                                @include('partials.empty-state', [
                                                    'title' => __('No audit entries recorded'),
                                                    'description' => __('Audit entries will appear here when recorded actions occur.'),
                                                    'icon' => 'layers',
                                                    'compact' => true,
                                                ])
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    {{ $logs->links() }}
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

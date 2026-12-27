@extends('layouts.app')

@section('title', __('Audit Log'))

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
                                <label for="user_id" class="form-label">{{ __('Acting user') }}</label>
                                <select class="form-select @error('user_id') is-invalid @enderror"
                                        id="user_id" name="user_id">
                                    <option value="">{{ __('Any user') }}</option>
                                    @foreach ($users as $candidate)
                                        <option value="{{ $candidate->id }}" @selected(($filters['user_id'] ?? null) == $candidate->id)>
                                            {{ $candidate->full_name }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('user_id')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-field">
                                <label for="action" class="form-label">{{ __('Action') }}</label>
                                <select class="form-select @error('action') is-invalid @enderror"
                                        id="action" name="action">
                                    <option value="">{{ __('Any action') }}</option>
                                    @foreach ($actions as $action)
                                        <option value="{{ $action }}" @selected(($filters['action'] ?? null) === $action)>
                                            {{ $action }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('action')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-field">
                                <label for="from" class="form-label">{{ __('From') }}</label>
                                <input type="date" class="form-control @error('from') is-invalid @enderror"
                                       id="from" name="from" value="{{ $filters['from'] ?? '' }}">
                                @error('from')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-field">
                                <label for="to" class="form-label">{{ __('To') }}</label>
                                <input type="date" class="form-control @error('to') is-invalid @enderror"
                                       id="to" name="to" value="{{ $filters['to'] ?? '' }}">
                                @error('to')
                                    <span class="invalid-feedback" role="alert">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="filter-actions">
                                <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-outline-secondary">{{ __('Clear filters') }}</a>
                                <button type="submit" class="btn btn-primary">
                                    @include('partials.submit-label', ['label' => __('Apply'), 'pending' => __('Applying…')])
                                </button>
                            </div>
                        </div>
                    </form>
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
                                        <td class="text-nowrap">{{ $log->timestamp->format('Y-m-d H:i:s') }}</td>
                                        <td class="col-title">{{ $log->user?->full_name ?? __('(deleted user)') }}</td>
                                        <td><code>{{ $log->action_performed }}</code></td>
                                        <td class="col-title">{{ $log->targetUser?->full_name ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4">
                                            @if ($logs->total() > 0)
                                                <h2 class="h6">{{ __('No results on this page') }}</h2>
                                                <p>{{ __('Results are available on another page.') }}</p>
                                                <a href="{{ route('admin.audit-logs.index', $filters) }}">{{ __('Return to first page') }}</a>
                                            @else
                                                @if ($filters)
                                                    <h2 class="h6">{{ __('No audit entries match these filters') }}</h2>
                                                    <p>{{ __('Change the selected filters or clear them.') }}</p>
                                                    <a href="{{ route('admin.audit-logs.index') }}">{{ __('Clear filters') }}</a>
                                                @else
                                                    <h2 class="h6">{{ __('No audit entries recorded') }}</h2>
                                                    <p class="mb-0">{{ __('Audit entries will appear here when recorded actions occur.') }}</p>
                                                @endif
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

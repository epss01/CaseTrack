@extends('layouts.app')

@section('title', __('Manage Accounts'))

@php
    $failedResetUserId = old('_reset_user_id');
    $failedResetUser = $failedResetUserId ? $users->firstWhere('id', (int) $failedResetUserId) : null;
    $reopenResetModal = $errors->has('password') && $failedResetUser !== null;
@endphp

@section('content')
<div class="container-fluid container-wide">
    <div class="row justify-content-center">
        <div class="col-12">
            <div class="page-heading"><h1>{{ __('Accounts') }}</h1></div>
            <div class="card">
                <div class="card-header">
                    {{ __('Manage Accounts') }}
                </div>

                <div class="card-body">
                    @if ($errors->any() && ! $reopenResetModal)
                        <div class="alert alert-danger" role="alert">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <div class="table-responsive" tabindex="0" role="region" aria-label="{{ __('Accounts') }}">
                        <table class="table align-middle table-data accounts-table">
                            <caption class="visually-hidden">{{ __('Every approved account, with role, status, and account actions.') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col" class="col-title">{{ __('Name') }}</th>
                                    <th scope="col">{{ __('Username') }}</th>
                                    <th scope="col">{{ __('Role') }}</th>
                                    <th scope="col">{{ __('Status') }}</th>
                                    <th scope="col">{{ __('Password') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($users as $user)
                                    @php
                                        $isSelf = $user->is(Auth::user());
                                        $isAdminRow = $user->isAdmin();
                                    @endphp
                                    <tr>
                                        <td class="col-title">
                                            {{ $user->full_name }}
                                            @if ($isSelf)
                                                <span class="badge bg-secondary">{{ __('you') }}</span>
                                            @endif
                                        </td>
                                        <td class="font-monospace">{{ $user->username }}</td>
                                        <td>
                                            @if ($isAdminRow || $isSelf)
                                                {{ $user->role->role_name }}
                                            @else
                                                <form data-submit-feedback data-submit-context="{{ $user->full_name }}" method="POST" action="{{ route('admin.users.role', $user) }}" class="account-role-form d-flex gap-2 flex-nowrap">
                                                    @csrf
                                                    @include('partials.submission-id')
                                                    @method('PUT')
                                                    <input type="hidden" name="_feedback_form" value="role-{{ $user->id }}">

                                                    <label for="role_id_{{ $user->id }}" class="visually-hidden">
                                                        {{ __('Role for :name', ['name' => $user->full_name]) }}
                                                    </label>
                                                    <select id="role_id_{{ $user->id }}" name="role_id" class="form-select form-select-sm" @if (old('_feedback_form') === 'role-'.$user->id && $errors->has('role_id')) aria-invalid="true" aria-describedby="role-error-{{ $user->id }}" @endif>
                                                        @foreach ($roles as $role)
                                                            <option value="{{ $role->id }}" @selected((string) (old('_feedback_form') === 'role-'.$user->id && is_scalar(old('role_id')) ? old('role_id') : $user->role_id) === (string) $role->id)>{{ $role->role_name }}</option>
                                                        @endforeach
                                                    </select>
                                                    @if (old('_feedback_form') === 'role-'.$user->id)
                                                        @error('role_id')<span id="role-error-{{ $user->id }}" class="text-danger" role="alert">{{ $message }}</span>@enderror
                                                    @endif

                                                    <button type="submit" class="btn btn-sm btn-outline-primary">
                                                        @include('partials.submit-label', ['label' => __('Save'), 'pending' => __('Saving…')])<span class="visually-hidden"> {{ __('role for') }} {{ $user->full_name }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($isSelf)
                                                <span class="badge {{ $user->is_active ? 'bg-success' : 'bg-secondary' }}">
                                                    {{ $user->is_active ? __('Active') : __('Inactive') }}
                                                </span>
                                            @else
                                                <form data-submit-feedback data-submit-context="{{ $user->full_name }}" method="POST" action="{{ route('admin.users.active', $user) }}" class="d-flex align-items-center gap-2">
                                                    @csrf
                                                    @include('partials.submission-id')
                                                    @method('PUT')
                                                    <input type="hidden" name="is_active" value="{{ $user->is_active ? '0' : '1' }}">

                                                    <span class="badge {{ $user->is_active ? 'bg-success' : 'bg-secondary' }}">
                                                        {{ $user->is_active ? __('Active') : __('Inactive') }}
                                                    </span>

                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                                        @include('partials.submit-label', ['label' => $user->is_active ? __('Deactivate') : __('Activate'), 'pending' => $user->is_active ? __('Deactivating…') : __('Activating…')])<span class="visually-hidden"> {{ $user->full_name }}</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                        <td>
                                            @unless ($isSelf)
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#adminPasswordResetModal"
                                                        data-reset-url="{{ route('admin.users.password', $user) }}"
                                                        data-user-id="{{ $user->id }}"
                                                        data-user-name="{{ $user->full_name }}"
                                                        data-user-username="{{ $user->username }}">
                                                    {{ __('Reset password') }}<span class="visually-hidden"> {{ __('for') }} {{ $user->full_name }}</span>
                                                </button>
                                            @endunless
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5">
                                        @include('partials.empty-state', [
                                            'title' => __('No approved accounts to display'),
                                            'description' => __('This list shows approved accounts. Pending requests appear under Registrations.'),
                                            'actionUrl' => route('admin.registrations.index'),
                                            'actionLabel' => __('Registrations'),
                                            'compact' => true,
                                        ])
                                    </td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade"
     id="adminPasswordResetModal"
     tabindex="-1"
     aria-labelledby="admin-reset-password-title"
     aria-hidden="true"
     data-reopen-on-load="{{ $reopenResetModal ? 'true' : 'false' }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form data-submit-feedback
                  data-admin-reset-form
                  data-submit-context="{{ $failedResetUser?->full_name ?? '' }}"
                  method="POST"
                  action="{{ $failedResetUser ? route('admin.users.password', $failedResetUser) : '#' }}">
                @csrf
                @include('partials.submission-id')
                @method('PUT')
                <input type="hidden" name="_reset_user_id" value="{{ old('_reset_user_id') }}" data-admin-reset-user-id>
                <input type="hidden" name="_reset_user_name" value="{{ old('_reset_user_name') }}" data-admin-reset-user-name>

                <div class="modal-header">
                    <h2 class="modal-title h5 mb-0" id="admin-reset-password-title">{{ __('Reset Password') }}</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Cancel') }}"></button>
                </div>

                <div class="modal-body">
                    <p class="text-muted mb-3">
                        {{ __('Setting a new password for:') }}
                        <strong class="text-body" data-admin-reset-user>{{ $failedResetUser ? $failedResetUser->full_name.' ('.$failedResetUser->username.')' : old('_reset_user_name') }}</strong>
                    </p>

                    <div class="mb-3">
                        <div class="ct-password-field">
                            <div class="form-floating">
                                <input id="admin_reset_password"
                                       type="password"
                                       name="password"
                                       class="form-control @if ($reopenResetModal) is-invalid @endif"
                                       placeholder=" "
                                       aria-describedby="admin-password-checklist @if ($reopenResetModal) admin-reset-password-error @endif"
                                       @if ($reopenResetModal) aria-invalid="true" @endif
                                       required
                                       autocomplete="new-password">
                                <label for="admin_reset_password">{{ __('New password') }}</label>
                            </div>
                            <button class="ct-password-toggle"
                                    type="button"
                                    data-password-toggle
                                    data-show-label="{{ __('Show new password') }}"
                                    data-hide-label="{{ __('Hide new password') }}"
                                    aria-label="{{ __('Show new password') }}"
                                    aria-pressed="false"
                                    aria-controls="admin_reset_password">
                                <span data-password-toggle-icon aria-hidden="true">
                                    @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                                </span>
                            </button>
                        </div>
                        @if ($reopenResetModal)
                            @error('password')
                                <span id="admin-reset-password-error" class="invalid-feedback d-block" role="alert" data-reset-server-error><strong>{{ $message }}</strong></span>
                            @enderror
                        @endif
                    </div>

                    <div class="mb-3">
                        <div class="ct-password-field">
                            <div class="form-floating">
                                <input id="admin_reset_password_confirmation"
                                       type="password"
                                       name="password_confirmation"
                                       class="form-control"
                                       placeholder=" "
                                       required
                                       autocomplete="new-password">
                                <label for="admin_reset_password_confirmation">{{ __('Confirm new password') }}</label>
                            </div>
                            <button class="ct-password-toggle"
                                    type="button"
                                    data-password-toggle
                                    data-show-label="{{ __('Show confirm password') }}"
                                    data-hide-label="{{ __('Hide confirm password') }}"
                                    aria-label="{{ __('Show confirm password') }}"
                                    aria-pressed="false"
                                    aria-controls="admin_reset_password_confirmation">
                                <span data-password-toggle-icon aria-hidden="true">
                                    @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                                </span>
                            </button>
                        </div>
                    </div>

                    @include('partials.password-checklist', [
                        'id' => 'admin-password-checklist',
                        'sourceId' => 'admin_reset_password',
                        'confirmId' => 'admin_reset_password_confirmation',
                        'visible' => $reopenResetModal,
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="submit" class="btn btn-primary">
                        @include('partials.submit-label', ['label' => __('Reset Password'), 'pending' => __('Resetting…')])
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

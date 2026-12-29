@extends('layouts.app')

@section('title', __('Change Password'))

@section('content')
<div class="container container-wide">
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            <div class="card">
                <div class="card-body p-4">
                    <h1 class="h4 mb-2">{{ __('Change Password') }}</h1>
                    <p class="text-muted mb-4">
                        @if ($forced)
                            {{ __('Your password was reset by an administrator or recovery operator. Choose a new password to continue using CaseTrack.') }}
                        @else
                            {{ __('Update your account password. Other active sessions on your account will be signed out.') }}
                        @endif
                    </p>

                    @if ($forced)
                        <div class="alert alert-warning" role="alert">
                            {{ __('Password change required before accessing other pages.') }}
                        </div>
                    @endif

                    <form data-submit-feedback method="POST" action="{{ route('password.change.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="mb-3">
                            <div class="ct-password-field">
                                <div class="form-floating">
                                    <input id="current_password"
                                           type="password"
                                           class="form-control @error('current_password') is-invalid @enderror"
                                           name="current_password"
                                           placeholder=" "
                                           required
                                           autocomplete="current-password"
                                           autofocus
                                           @error('current_password') aria-invalid="true" aria-describedby="current-password-error" @enderror>
                                    <label for="current_password">{{ __('Current password') }}</label>
                                </div>
                                <button type="button"
                                        class="ct-password-toggle"
                                        data-password-toggle
                                        data-show-label="{{ __('Show current password') }}"
                                        data-hide-label="{{ __('Hide current password') }}"
                                        aria-label="{{ __('Show current password') }}"
                                        aria-pressed="false"
                                        aria-controls="current_password">
                                    <span data-password-toggle-icon aria-hidden="true">
                                        @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                                    </span>
                                </button>
                            </div>
                            @error('current_password')
                                <span id="current-password-error" class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <div class="ct-password-field">
                                <div class="form-floating">
                                    <input id="new_password"
                                           type="password"
                                           class="form-control @error('password') is-invalid @enderror"
                                           name="password"
                                           placeholder=" "
                                           required
                                           autocomplete="new-password"
                                           aria-describedby="change-password-checklist @error('password') new-password-error @enderror"
                                           @error('password') aria-invalid="true" @enderror>
                                    <label for="new_password">{{ __('New password') }}</label>
                                </div>
                                <button type="button"
                                        class="ct-password-toggle"
                                        data-password-toggle
                                        data-show-label="{{ __('Show new password') }}"
                                        data-hide-label="{{ __('Hide new password') }}"
                                        aria-label="{{ __('Show new password') }}"
                                        aria-pressed="false"
                                        aria-controls="new_password">
                                    <span data-password-toggle-icon aria-hidden="true">
                                        @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                                    </span>
                                </button>
                            </div>
                            @error('password')
                                <span id="new-password-error" class="invalid-feedback d-block" role="alert">{{ $message }}</span>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <div class="ct-password-field">
                                <div class="form-floating">
                                    <input id="new_password_confirmation"
                                           type="password"
                                           class="form-control"
                                           name="password_confirmation"
                                           placeholder=" "
                                           required
                                           autocomplete="new-password">
                                    <label for="new_password_confirmation">{{ __('Confirm new password') }}</label>
                                </div>
                                <button type="button"
                                        class="ct-password-toggle"
                                        data-password-toggle
                                        data-show-label="{{ __('Show confirmation password') }}"
                                        data-hide-label="{{ __('Hide confirmation password') }}"
                                        aria-label="{{ __('Show confirmation password') }}"
                                        aria-pressed="false"
                                        aria-controls="new_password_confirmation">
                                    <span data-password-toggle-icon aria-hidden="true">
                                        @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                                    </span>
                                </button>
                            </div>
                        </div>

                        @include('partials.password-checklist', [
                            'id' => 'change-password-checklist',
                            'sourceId' => 'new_password',
                            'confirmId' => 'new_password_confirmation',
                            'visible' => true,
                        ])

                        <div class="d-flex flex-wrap justify-content-end gap-2 mt-4">
                            @unless ($forced)
                                <a href="{{ route('home') }}" class="btn btn-outline-secondary">{{ __('Cancel') }}</a>
                            @endunless
                            <button type="submit" class="btn btn-primary">
                                @include('partials.submit-label', ['label' => __('Update Password'), 'pending' => __('Updating…')])
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

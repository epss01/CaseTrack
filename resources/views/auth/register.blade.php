@extends('layouts.guest')

@section('title', __('Request access'))
@section('auth_form_class', 'auth-form--wide')

@section('content')
<header class="auth-heading">
    <h1>{{ __('Request access') }}</h1>
    <p>{{ __('For internal staff. An administrator must approve your account and role before you can sign in.') }}</p>
</header>
<form data-submit-feedback class="auth-panel" method="POST" action="{{ route('register') }}">
    @csrf
    @include('partials.submission-id')

    <fieldset class="auth-section">
        <legend class="auth-section__title">{{ __('Staff & office') }}</legend>
        <div class="row g-3">
            <div class="col-sm-6">
                <div class="form-floating">
                    <input id="first_name" type="text" class="form-control @error('first_name') is-invalid @enderror" name="first_name" value="{{ old('first_name') }}" placeholder=" " required autocomplete="given-name" autofocus>
                    <label for="first_name">{{ __('First Name') }}</label>
                    @error('first_name')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-floating">
                    <input id="last_name" type="text" class="form-control @error('last_name') is-invalid @enderror" name="last_name" value="{{ old('last_name') }}" placeholder=" " required autocomplete="family-name">
                    <label for="last_name">{{ __('Last Name') }}</label>
                    @error('last_name')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-floating">
                    <input id="office_region" type="text" class="form-control @error('office_region') is-invalid @enderror" name="office_region" value="{{ old('office_region', 'CHR Region VIII') }}" placeholder=" " required>
                    <label for="office_region">{{ __('Office Region') }}</label>
                    @error('office_region')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-floating">
                    <select id="role_id" class="form-select @error('role_id') is-invalid @enderror" name="role_id" required>
                        <option value="" disabled {{ old('role_id') ? '' : 'selected' }}>{{ __('Select a role') }}</option>
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected(old('role_id') == $role->id)>{{ $role->role_name }}</option>
                        @endforeach
                    </select>
                    <label for="role_id">{{ __('Role') }}</label>
                    @error('role_id')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
            </div>
        </div>
    </fieldset>

    <fieldset class="auth-section">
        <legend class="auth-section__title">{{ __('Sign-in credentials') }}</legend>
        <div class="row g-3">
            <div class="col-12">
                <div class="form-floating">
                    <input id="username" type="text" class="form-control @error('username') is-invalid @enderror" name="username" value="{{ old('username') }}" placeholder=" " required autocomplete="username">
                    <label for="username">{{ __('Username') }}</label>
                    @error('username')
                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                    @enderror
                </div>
            </div>
            <div class="col-sm-6">
                <div class="ct-password-field">
                    <div class="form-floating">
                        <input id="password" type="password" class="form-control @error('password') is-invalid @enderror" name="password" placeholder=" " aria-describedby="register-password-checklist @error('password') register-password-error @enderror" @error('password') aria-invalid="true" @enderror required autocomplete="new-password">
                        <label for="password">{{ __('Password') }}</label>
                    </div>
                    <button class="ct-password-toggle"
                            type="button"
                            data-password-toggle
                            data-show-label="{{ __('Show password') }}"
                            data-hide-label="{{ __('Hide password') }}"
                            aria-label="{{ __('Show password') }}"
                            aria-pressed="false"
                            aria-controls="password">
                        <span data-password-toggle-icon aria-hidden="true">
                            @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                        </span>
                    </button>
                </div>
                @error('password')
                    <span id="register-password-error" class="invalid-feedback d-block" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <div class="ct-password-field">
                    <div class="form-floating">
                        <input id="password-confirm" type="password" class="form-control" name="password_confirmation" placeholder=" " required autocomplete="new-password">
                        <label for="password-confirm">{{ __('Confirm Password') }}</label>
                    </div>
                    <button class="ct-password-toggle"
                            type="button"
                            data-password-toggle
                            data-show-label="{{ __('Show confirm password') }}"
                            data-hide-label="{{ __('Hide confirm password') }}"
                            aria-label="{{ __('Show confirm password') }}"
                            aria-pressed="false"
                            aria-controls="password-confirm">
                        <span data-password-toggle-icon aria-hidden="true">
                            @include('partials.icon', ['name' => 'eye', 'class' => 'ct-icon'])
                        </span>
                    </button>
                </div>
            </div>
        </div>

        @include('partials.password-checklist', [
            'id' => 'register-password-checklist',
            'sourceId' => 'password',
            'confirmId' => 'password-confirm',
            'visible' => $errors->has('password'),
        ])
    </fieldset>

    <button type="submit" class="btn btn-primary w-100 mt-3">
        @include('partials.submit-label', ['label' => __('Request access'), 'pending' => __('Requesting access…')])
    </button>
</form>
<p class="auth-footer">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
@endsection

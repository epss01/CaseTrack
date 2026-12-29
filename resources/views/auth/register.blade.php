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
        <div class="row gx-3">
            <div class="col-sm-6">
                <label for="first_name" class="form-label">{{ __('First Name') }}</label>
                <input id="first_name" type="text" class="form-control @error('first_name') is-invalid @enderror" name="first_name" value="{{ old('first_name') }}" placeholder="{{ __('e.g. Juan') }}" required autocomplete="given-name" autofocus>
                @error('first_name')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <label for="last_name" class="form-label">{{ __('Last Name') }}</label>
                <input id="last_name" type="text" class="form-control @error('last_name') is-invalid @enderror" name="last_name" value="{{ old('last_name') }}" placeholder="{{ __('e.g. Dela Cruz') }}" required autocomplete="family-name">
                @error('last_name')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <label for="office_region" class="form-label">{{ __('Office Region') }}</label>
                <input id="office_region" type="text" class="form-control @error('office_region') is-invalid @enderror" name="office_region" value="{{ old('office_region', 'CHR Region VIII') }}" placeholder="{{ __('e.g. CHR Region VIII') }}" required>
                @error('office_region')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <label for="role_id" class="form-label">{{ __('Role') }}</label>
                <select id="role_id" class="form-select @error('role_id') is-invalid @enderror" name="role_id" required>
                    <option value="" disabled {{ old('role_id') ? '' : 'selected' }}>{{ __('Select a role') }}</option>
                    @foreach ($roles as $role)
                        <option value="{{ $role->id }}" @selected(old('role_id') == $role->id)>{{ $role->role_name }}</option>
                    @endforeach
                </select>
                @error('role_id')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
        </div>
    </fieldset>

    <fieldset class="auth-section">
        <legend class="auth-section__title">{{ __('Sign-in credentials') }}</legend>
        <div class="row gx-3">
            <div class="col-12">
                <label for="username" class="form-label">{{ __('Username') }}</label>
                <input id="username" type="text" class="form-control @error('username') is-invalid @enderror" name="username" value="{{ old('username') }}" placeholder="{{ __('e.g. j.delacruz') }}" required autocomplete="username">
                @error('username')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <label for="password" class="form-label">{{ __('Password') }}</label>
                <input id="password" type="password" class="form-control @error('password') is-invalid @enderror" name="password" placeholder="{{ __('At least 8 characters') }}" aria-describedby="password-help" required autocomplete="new-password">
                @error('password')
                    <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                @enderror
            </div>
            <div class="col-sm-6">
                <label for="password-confirm" class="form-label">{{ __('Confirm Password') }}</label>
                <input id="password-confirm" type="password" class="form-control" name="password_confirmation" placeholder="{{ __('Re-enter password') }}" required autocomplete="new-password">
            </div>
        </div>
        <p id="password-help" class="form-text auth-password-hint">{{ __('Use at least 8 characters with a mix of letters, numbers, and symbols.') }}</p>
    </fieldset>

    <button type="submit" class="btn btn-primary w-100 mt-3">
        @include('partials.submit-label', ['label' => __('Request access'), 'pending' => __('Requesting access…')])
    </button>
</form>
<p class="auth-footer">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
@endsection

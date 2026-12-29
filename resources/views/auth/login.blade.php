@extends('layouts.guest')

@section('title', __('Sign in'))

@section('content')
<header class="auth-heading">
    <h1>{{ __('Sign in') }}</h1>
    <p>{{ __('Welcome back. Sign in to your CaseTrack workspace.') }}</p>
</header>

<form data-submit-feedback class="auth-panel" method="POST" action="{{ route('login') }}">
    @csrf
    <div class="form-floating mb-3">
        <input id="username" type="text" class="form-control @error('username') is-invalid @enderror"
               name="username" value="{{ old('username') }}" placeholder=" " required autocomplete="username" autofocus
               @error('username') aria-invalid="true" aria-describedby="username-error" @enderror>
        <label for="username">{{ __('Username') }}</label>
        @error('username')
            <span id="username-error" class="invalid-feedback" role="alert">{{ $message }}</span>
        @enderror
    </div>

    <div class="mb-3">
        <div class="ct-password-field">
            <div class="form-floating">
                <input id="password" type="password" class="form-control @error('password') is-invalid @enderror"
                       name="password" placeholder=" " required autocomplete="current-password"
                       @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                <label for="password">{{ __('Password') }}</label>
            </div>
            <button id="toggle-password"
                    class="ct-password-toggle"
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
            <span id="password-error" class="invalid-feedback d-block" role="alert">{{ $message }}</span>
        @enderror
    </div>

    <div class="form-check form-switch ct-switch auth-remember">
        <input class="form-check-input" type="checkbox" role="switch" name="remember" id="remember" @checked(old('remember'))>
        <label class="form-check-label" for="remember">{{ __('Keep me signed in on this workstation') }}</label>
    </div>

    <button type="submit" class="btn btn-primary w-100">
        @include('partials.submit-label', ['label' => __('Sign in'), 'pending' => __('Signing in…')])
    </button>
</form>
<p class="auth-help">{{ __('On a shared workstation, leave “Keep me signed in” turned off.') }}</p>
<p class="auth-help">{{ __('Forgot your password? Contact your administrator to reset it.') }}</p>
<p class="auth-footer">{{ __('Need an account?') }} <a href="{{ route('register') }}">{{ __('Request access') }}</a></p>
@endsection

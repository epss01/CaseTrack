@extends('layouts.app')

@section('title', __('Confirm password'))

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header"><h1 class="h5 mb-0">{{ __('Confirm Password') }}</h1></div>

                <div class="card-body">
                    <p class="text-muted mb-3">{{ __('Please confirm your password before continuing.') }}</p>

                    <form data-submit-feedback method="POST" action="{{ route('password.confirm') }}">
                        @csrf

                        <div class="mb-3">
                            <div class="ct-password-field">
                                <div class="form-floating">
                                    <input id="password" type="password" class="form-control @error('password') is-invalid @enderror" name="password" placeholder=" " required autocomplete="current-password" autofocus>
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
                                <span class="invalid-feedback d-block" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">
                                @include('partials.submit-label', ['label' => __('Confirm Password'), 'pending' => __('Confirming…')])
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

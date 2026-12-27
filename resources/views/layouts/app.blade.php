<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@hasSection('title')@yield('title') &middot; @endif{{ config('app.name', 'CaseTrack') }}</title>

    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body>
    <div class="visually-hidden" role="status" aria-atomic="true" data-submission-status></div>
    <div id="app">
        <a class="skip-link" href="#content">{{ __('Skip to main content') }}</a>

        <nav class="navbar navbar-expand-lg navbar-dark workspace-nav" aria-label="{{ __('Main navigation') }}">
            <div class="container-fluid container-wide">
                <a class="navbar-brand" href="{{ url('/') }}">
                    <span class="brand-mark" aria-hidden="true">CT</span>
                    {{ config('app.name', 'CaseTrack') }}
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarSupportedContent" aria-controls="navbarSupportedContent" aria-expanded="false">
                    {{ __('Menu') }} <span class="navbar-toggler-icon" aria-hidden="true"></span>
                </button>

                <div class="collapse navbar-collapse" id="navbarSupportedContent">
                    <ul class="navbar-nav me-auto">
                        @auth
                            @if (Auth::user()->isAdmin())
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('home')) active @endif"
                                       @if (request()->routeIs('home')) aria-current="page" @endif
                                       href="{{ route('home') }}">{{ __('Dashboard') }}</a>
                                </li>
                            @endif
                            @if (Auth::user()->hasRole(...App\Models\Role::CASE_HANDLING))
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('home')) active @endif"
                                       @if (request()->routeIs('home')) aria-current="page" @endif
                                       href="{{ route('home') }}">{{ __('Dashboard') }}</a>
                                </li>
                            @endif

                            @can('viewAny', App\Models\CaseModel::class)
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('cases.*')) active @endif"
                                       @if (request()->routeIs('cases.*')) aria-current="page" @endif
                                       href="{{ route('cases.index') }}">{{ __('Cases') }}</a>
                                </li>
                            @endcan

                            @if (Auth::user()->hasRole(...App\Models\Role::CASE_HANDLING))
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('alerts.*')) active @endif"
                                       @if (request()->routeIs('alerts.*')) aria-current="page" @endif
                                       href="{{ route('alerts.index') }}">{{ __('Alerts') }}</a>
                                </li>
                            @endif

                            @if (Auth::user()->hasRole(...App\Models\Role::CASE_HANDLING))
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('reports.*')) active @endif"
                                       @if (request()->routeIs('reports.*')) aria-current="page" @endif
                                       href="{{ route('reports.index') }}">{{ __('Reports') }}</a>
                                </li>
                            @endif

                            @if (Auth::user()->isSupervisor())
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('workload.*')) active @endif"
                                       @if (request()->routeIs('workload.*')) aria-current="page" @endif
                                       href="{{ route('workload.index') }}">{{ __('Workload') }}</a>
                                </li>

                            @endif

                            @if (Auth::user()->isAdmin())
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('admin.registrations.*')) active @endif"
                                       @if (request()->routeIs('admin.registrations.*')) aria-current="page" @endif
                                       href="{{ route('admin.registrations.index') }}">{{ __('Registrations') }}</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('admin.users.*')) active @endif"
                                       @if (request()->routeIs('admin.users.*')) aria-current="page" @endif
                                       href="{{ route('admin.users.index') }}">{{ __('Accounts') }}</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('admin.audit-logs.*')) active @endif"
                                       @if (request()->routeIs('admin.audit-logs.*')) aria-current="page" @endif
                                       href="{{ route('admin.audit-logs.index') }}">{{ __('Audit Log') }}</a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link @if (request()->routeIs('admin.backup-status')) active @endif"
                                       @if (request()->routeIs('admin.backup-status')) aria-current="page" @endif
                                       href="{{ route('admin.backup-status') }}">{{ __('Backup status') }}</a>
                                </li>
                            @endif
                        @endauth
                    </ul>

                    <ul class="navbar-nav ms-auto">
                        @guest
                            @if (Route::has('login'))
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('login') }}">{{ __('Login') }}</a>
                                </li>
                            @endif

                            @if (Route::has('register'))
                                <li class="nav-item">
                                    <a class="nav-link" href="{{ route('register') }}">{{ __('Register') }}</a>
                                </li>
                            @endif
                        @else
                            @php
                                $navUser = Auth::user();
                                $navInitials = trim(
                                    mb_substr((string) $navUser->first_name, 0, 1)
                                    .mb_substr((string) $navUser->last_name, 0, 1)
                                );
                                if ($navInitials === '') {
                                    $navInitials = mb_substr((string) ($navUser->full_name ?: $navUser->username), 0, 2);
                                }
                                $navInitials = mb_strtoupper($navInitials);
                                $navRole = $navUser->role?->role_name;
                            @endphp
                            <li class="nav-item dropdown">
                                <button id="navbarDropdown"
                                        class="nav-link dropdown-toggle account-toggle"
                                        type="button"
                                        data-bs-toggle="dropdown"
                                        aria-expanded="false"
                                        aria-label="{{ __('Account menu for :name (:role)', ['name' => $navUser->full_name, 'role' => $navRole]) }}"
                                        title="{{ $navUser->full_name }}{{ $navRole ? ' · '.$navRole : '' }}">
                                    <span class="avatar-initials avatar-initials--nav" aria-hidden="true">{{ $navInitials }}</span>
                                    <span class="d-lg-none account-toggle__mobile-label">
                                        <span class="d-block fw-semibold">{{ $navUser->full_name }}</span>
                                        @if ($navRole)
                                            <span class="account-role">{{ $navRole }}</span>
                                        @endif
                                    </span>
                                </button>

                                <div class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                                    <div class="px-3 py-2 account-identity">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="avatar-initials avatar-initials--sm" aria-hidden="true">{{ $navInitials }}</span>
                                            <div class="min-w-0">
                                                <strong class="d-block text-truncate">{{ $navUser->full_name }}</strong>
                                                @if ($navRole)
                                                    <span class="text-muted small">{{ $navRole }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                    <hr class="dropdown-divider">
                                    <form data-submit-feedback action="{{ route('logout') }}" method="POST">
                                        @csrf

                                        <button type="submit" class="dropdown-item">
                                            @include('partials.submit-label', ['label' => __('Logout'), 'pending' => __('Signing out…')])
                                        </button>
                                    </form>
                                </div>
                            </li>
                        @endguest
                    </ul>
                </div>
            </div>
        </nav>

        <main class="py-4" id="content">
            @yield('content')
        </main>

        @auth
            @if (Auth::user()->hasRole(...App\Models\Role::CASE_HANDLING))
                @include('cases.partials.drawer')
            @endif
        @endauth
    </div>

    @stack('scripts')
</body>
</html>

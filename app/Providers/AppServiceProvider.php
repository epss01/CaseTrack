<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // SessionGuard::login() fires unconditionally (e.g., pending registrations before logout and
        // deactivated remember-me sessions before middleware aborts), so gate audit logging here.
        Event::listen(function (Login $event) {
            if ($event->user instanceof User
                && $event->user->registration_status === User::REGISTRATION_APPROVED
                && $event->user->is_active) {
                AuditLog::record($event->user, null, AuditLog::ACTION_LOGIN);
            }
        });

        Event::listen(function (Lockout $event) {
            $user = User::query()
                ->where('username', $event->request->input('username'))
                ->approved()
                ->where('is_active', true)
                ->first();

            if ($user !== null) {
                AuditLog::record($user, null, AuditLog::ACTION_LOGIN_LOCKOUT);
            }
        });
    }
}

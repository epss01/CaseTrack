<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    use AuthenticatesUsers {
        hasTooManyLoginAttempts as protected hasTooManyUsernameAttempts;
        incrementLoginAttempts as protected incrementUsernameAttempts;
        sendLockoutResponse as protected sendUsernameLockoutResponse;
    }

    public const MAX_IP_ATTEMPTS = 20;

    protected $redirectTo = '/home';

    // Read dynamically by ThrottlesLogins::decayMinutes() via property_exists().
    protected $decayMinutes = 3;

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
        $this->middleware('auth')->only('logout');
    }

    public function username()
    {
        return 'username';
    }

    protected function attemptLogin(Request $request)
    {
        // Persistent remember-me cookies are disabled on shared CHR office workstations.
        return $this->guard()->attempt($this->credentials($request), false);
    }

    protected function hasTooManyLoginAttempts(Request $request)
    {
        return $this->hasTooManyUsernameAttempts($request)
            || RateLimiter::tooManyAttempts($this->ipThrottleKey($request), self::MAX_IP_ATTEMPTS);
    }

    protected function incrementLoginAttempts(Request $request)
    {
        $this->incrementUsernameAttempts($request);
        RateLimiter::hit($this->ipThrottleKey($request), $this->decayMinutes() * 60);
    }

    protected function sendLockoutResponse(Request $request)
    {
        if (! $this->hasTooManyUsernameAttempts($request)
            && RateLimiter::tooManyAttempts($this->ipThrottleKey($request), self::MAX_IP_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($this->ipThrottleKey($request));

            throw ValidationException::withMessages([
                $this->username() => [trans('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ])],
            ])->status(Response::HTTP_TOO_MANY_REQUESTS);
        }

        return $this->sendUsernameLockoutResponse($request);
    }

    /**
     * Non-password keys filter the user query so disqualified accounts fail with the generic login error.
     *
     * @return array<string, mixed>
     */
    protected function credentials(Request $request)
    {
        return $request->only($this->username(), 'password') + [
            'registration_status' => User::REGISTRATION_APPROVED,
            'is_active' => true,
        ];
    }

    private function ipThrottleKey(Request $request): string
    {
        return 'login:ip:'.($request->ip() ?: 'unknown');
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;

class LoginController extends Controller
{
    use AuthenticatesUsers;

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
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class RegisterController extends Controller
{
    use RegistersUsers;

    protected $redirectTo = '/home';

    public function __construct()
    {
        $this->middleware('guest');
        $this->middleware('throttle:5,1')->only('register');
        $this->middleware('submission:register')->only('register');
    }

    public function showRegistrationForm()
    {
        return view('auth.register', ['roles' => Role::query()->whereIn('role_name', Role::CASE_HANDLING)->orderBy('role_name')->get()]);
    }

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'username' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'office_region' => ['required', 'string', 'max:255'],
            'role_id' => ['required', Role::selectableRoleRule()],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);
    }

    protected function create(array $data)
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'username' => $data['username'],
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'office_region' => $data['office_region'],
                'password' => Hash::make($data['password']),
                'role_id' => $data['role_id'],
                'registration_status' => User::REGISTRATION_PENDING,
            ]);

            AuditLog::record($user, null, AuditLog::ACTION_ACCOUNT_CREATED, $user);

            return $user;
        });
    }

    public function register(Request $request)
    {
        $this->validator($request->all())->validate();
        $user = $this->create($request->all());
        event(new Registered($user));

        // Pending registrants never sign in; keep the guest session usable for a retry.
        return redirect()->route('login')
            ->with('status', __('Your account has been submitted and is awaiting administrator approval.'));
    }
}

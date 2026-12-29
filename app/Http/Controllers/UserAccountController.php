<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountPasswordRequest;
use App\Http\Requests\UpdateAccountRoleRequest;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AccountCredentialService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserAccountController extends Controller
{
    public function __construct()
    {
        $this->middleware('submission:account')->only(['updateActive', 'updatePassword']);
        $this->middleware('submission:role')->only('updateRole');
    }

    public function index()
    {
        $users = User::query()
            ->with('role')
            ->where('registration_status', User::REGISTRATION_APPROVED)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();

        $roles = Role::query()->whereIn('role_name', Role::CASE_HANDLING)->orderBy('role_name')->get();

        return view('admin.users', ['users' => $users, 'roles' => $roles]);
    }

    public function updateActive(Request $request, User $user, AccountCredentialService $credentials)
    {
        abort_if($user->is($request->user()), 403);

        $validated = $request->validate(['is_active' => ['required', 'boolean']]);

        DB::transaction(function () use ($request, $user, $validated, $credentials) {
            $user->update(['is_active' => $validated['is_active']]);

            if (! $validated['is_active']) {
                $credentials->revokeSessions($user);
            }

            AuditLog::record(
                $request->user(),
                null,
                $validated['is_active'] ? AuditLog::ACTION_ACCOUNT_ACTIVATED : AuditLog::ACTION_ACCOUNT_DEACTIVATED,
                $user
            );
        });

        return redirect()
            ->route('admin.users.index')
            ->with('status', __(':name updated.', ['name' => $user->full_name]));
    }

    public function updateRole(UpdateAccountRoleRequest $request, User $user, AccountCredentialService $credentials)
    {
        abort_if($user->is($request->user()) || $user->isAdmin(), 403);

        DB::transaction(function () use ($request, $user, $credentials) {
            $user->update($request->validated());
            $credentials->revokeSessions($user);

            AuditLog::record($request->user(), null, AuditLog::ACTION_ACCOUNT_ROLE_CHANGED, $user);
        });

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('Role updated for :name.', ['name' => $user->full_name]));
    }

    public function updatePassword(UpdateAccountPasswordRequest $request, User $user, AccountCredentialService $credentials)
    {
        abort_if($user->is($request->user()), 403);

        $credentials->resetPassword($request->user(), $user, $request->validated('password'));

        return redirect()
            ->route('admin.users.index')
            ->with('status', __('Password reset for :name.', ['name' => $user->full_name]));
    }
}

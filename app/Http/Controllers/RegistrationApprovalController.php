<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistrationApprovalController extends Controller
{
    public function __construct()
    {
        $this->middleware('submission:account')->only(['approve', 'reject']);
    }

    public function index()
    {
        $pending = User::query()
            ->where('registration_status', User::REGISTRATION_PENDING)
            ->with('role')
            ->orderBy('created_at')
            ->get();

        return view('admin.registrations', ['pending' => $pending]);
    }

    public function approve(Request $request, User $user)
    {
        abort_if($user->is($request->user()), 403);

        DB::transaction(function () use ($request, $user) {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($locked->registration_status === User::REGISTRATION_PENDING, 409);

            $locked->update([
                'registration_status' => User::REGISTRATION_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            AuditLog::record($request->user(), null, AuditLog::ACTION_REGISTRATION_APPROVED, $locked);
        });

        return redirect()
            ->route('admin.registrations.index')
            ->with('status', __('Approved :name.', ['name' => $user->full_name]));
    }

    public function reject(Request $request, User $user)
    {
        abort_if($user->is($request->user()), 403);

        DB::transaction(function () use ($request, $user) {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            abort_unless($locked->registration_status === User::REGISTRATION_PENDING, 409);

            $locked->update(['registration_status' => User::REGISTRATION_REJECTED]);

            AuditLog::record($request->user(), null, AuditLog::ACTION_REGISTRATION_REJECTED, $locked);
        });

        return redirect()
            ->route('admin.registrations.index')
            ->with('status', __('Rejected :name.', ['name' => $user->full_name]));
    }
}

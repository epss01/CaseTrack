<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountCredentialService
{
    public function revokeSessions(User $target): void
    {
        $target->setRememberToken(Str::random(60));
        $target->save();

        DB::table('sessions')->where('user_id', $target->id)->delete();
    }

    public function resetPassword(User $actor, User $target, string $password): void
    {
        DB::transaction(function () use ($actor, $target, $password) {
            $target->password = $password;
            $target->must_change_password = true;
            $this->revokeSessions($target);

            AuditLog::record($actor, null, AuditLog::ACTION_ACCOUNT_PASSWORD_RESET, $target);
        });
    }

    public function changeOwnPassword(User $user, string $password, string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId) {
            $user->password = $password;
            $user->must_change_password = false;
            $user->setRememberToken(Str::random(60));
            $user->save();

            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', $currentSessionId)
                ->delete();

            AuditLog::record($user, null, AuditLog::ACTION_PASSWORD_CHANGED);
        });
    }
}

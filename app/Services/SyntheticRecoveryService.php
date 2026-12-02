<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Called only after the offline tool verifies the disposable restore identity. */
class SyntheticRecoveryService
{
    public function reconcile(array $register, array $quarantinedWork): array
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'casetrack_backup_restore'
            || (int) $connection->getConfig('port') !== 3319
            || $connection->getConfig('host') !== '127.0.0.1'
            || $connection->getConfig('username') !== 'casetrack_app'
            || config('app.env') !== 'testing'
            || config('session.driver') !== 'database'
            || config('session.table') !== 'sessions'
            || config('session.connection') !== null
            || config('cache.default') !== 'database'
            || config('cache.stores.database.connection') !== null
            || config('cache.stores.database.table') !== 'cache'
            || config('cache.stores.database.lock_connection') !== null
            || config('cache.stores.database.lock_table') !== 'cache_locks'
            || config('queue.default') !== 'database'
            || config('queue.connections.database.connection') !== null
            || config('queue.connections.database.table') !== 'jobs'
            || config('filesystems.default') !== 'local') {
            throw new RuntimeException('Unsupported recovery environment or stores.');
        }

        if (($register['environment'] ?? null) !== 'casetrack-synthetic-20261129'
            || ($register['operator'] ?? null) !== 'synthetic-operator'
            || ($register['complete'] ?? null) !== true
            || ($register['unknown_changes'] ?? null) !== false
            || ! is_array($register['accounts'] ?? null)) {
            throw new RuntimeException('Incomplete security change register.');
        }
        $tables = ['jobs' => 'id', 'job_batches' => 'id', 'failed_jobs' => 'id', 'cache' => 'key', 'cache_locks' => 'key'];
        if (array_keys($quarantinedWork) !== array_keys($tables)) {
            throw new RuntimeException('Unsupported quarantine stores.');
        }
        $server = DB::selectOne('SELECT @@port AS port, @@datadir AS datadir');
        $expected = 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/restore-db/data';
        if ((int) $server->port !== 3319 || strcasecmp(rtrim(str_replace('\\', '/', $server->datadir), '/'), $expected) !== 0) {
            throw new RuntimeException('Restore server identity differs.');
        }

        return DB::transaction(function () use ($register, $quarantinedWork, $tables) {
            $users = User::with('role')->orderBy('id')->lockForUpdate()->get();
            $actor = $users->firstWhere('username', $register['actor'] ?? null);
            if (! $actor || ! $actor->isAdmin() || ! $actor->is_active
                || $actor->registration_status !== User::REGISTRATION_APPROVED) {
                throw new RuntimeException('Approved recovery audit actor required.');
            }
            $accounts = $register['accounts'];
            if (count($accounts) !== $users->count()
                || array_column($accounts, 'id') !== $users->pluck('id')->all()) {
                throw new RuntimeException('Account register coverage differs.');
            }
            $roles = Role::pluck('id', 'role_name');
            foreach ($users as $index => $user) {
                $entry = $accounts[$index];
                if (($entry['username'] ?? null) !== $user->username
                    || ! is_bool($entry['is_active'] ?? null)
                    || ! in_array($entry['role'] ?? null, [Role::ADMIN, Role::SUPERVISOR, Role::INVESTIGATOR], true)
                    || ! isset($roles[$entry['role']])
                    || ($user->is($actor) && ($entry['role'] !== Role::ADMIN || ! $entry['is_active']))) {
                    throw new RuntimeException('Invalid account reconciliation entry.');
                }
            }
            foreach ($tables as $table => $key) {
                $actual = DB::table($table)->orderBy($key)->get()->map(fn ($row) => (array) $row)->all();
                if ($actual !== ($quarantinedWork[$table] ?? null)) {
                    throw new RuntimeException('Work changed after quarantine capture.');
                }
            }

            $passwords = [];
            foreach ($users as $index => $user) {
                $entry = $accounts[$index];
                if ($user->is_active !== $entry['is_active']) {
                    $user->is_active = $entry['is_active'];
                    AuditLog::record($actor, null, $entry['is_active'] ? AuditLog::ACTION_ACCOUNT_ACTIVATED : AuditLog::ACTION_ACCOUNT_DEACTIVATED, $user);
                }
                if ($user->role_id !== $roles[$entry['role']]) {
                    $user->role_id = $roles[$entry['role']];
                    AuditLog::record($actor, null, AuditLog::ACTION_ACCOUNT_ROLE_CHANGED, $user);
                }
                $user->save();
                $passwords[$user->username] = Str::password(32);
                app(AccountCredentialService::class)->resetPassword($actor, $user, $passwords[$user->username]);
                AuditLog::record($actor, null, AuditLog::ACTION_RECOVERY_RECONCILED, $user, 'Approved synthetic recovery; all previous credentials revoked.');
            }
            // Includes anonymous and orphaned sessions, beyond resetPassword's account rows.
            DB::table('sessions')->delete();
            foreach (array_keys($quarantinedWork) as $table) {
                DB::table($table)->delete();
            }
            AuditLog::record($actor, null, AuditLog::ACTION_RECOVERY_WORK_QUARANTINED);

            return $passwords;
        });
    }
}

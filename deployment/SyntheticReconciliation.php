<?php

namespace CaseTrack\Backup;

use App\Services\SyntheticRecoveryService;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

require_once __DIR__.'/backup/Operator.php';

/** Only called after the entry point verifies the isolated restore and signed register. */
class SyntheticReconciliation
{
    public static function execute(callable $operation, ?array &$profile): bool
    {
        $warning = static function (): never {
            throw new RuntimeException('check_failed');
        };
        $previous = set_error_handler($warning);
        try {
            $operation();

            return true;
        } catch (Throwable) {
            // Laravel bootstrap may replace the entry handler; publication needs its own scope.
            set_error_handler($warning);
            try {
                if ($profile !== null) {
                    StatusStore::publish($profile, StatusStore::result($profile, [
                        'failure' => ['id' => bin2hex(random_bytes(16)), 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'code' => 'reconciliation_failed'],
                    ]));
                }
            } catch (Throwable) {
                // Missing/corrupt trusted state is never initialized by error handling.
            } finally {
                restore_error_handler();
            }

            return false;
        } finally {
            set_error_handler($previous);
        }
    }

    public static function assertUnattempted(array $profile, string $capture): void
    {
        Guard::id($capture);
        $base = $profile['root'].'/evidence/';
        foreach (['reconciliation-'.$capture.'-work.box', 'reconciliation-'.$capture.'.box', 'reconciliation-'.$capture.'.json', 'quarantined-imports-'.$capture] as $artifact) {
            $path = Guard::path($base.$artifact, $profile['root'], false);
            if (file_exists($path)) {
                Guard::fail();
            }
        }
    }

    public function reconcile(array $profile, string $home, string $capture, array $register, string $registerJson): void
    {
        self::assertUnattempted($profile, $capture);
        $destination = $profile['root'].'/evidence/reconciliation-'.$capture;
        $key = file_get_contents(Guard::path($profile['keys']['recovery'], $profile['root']));
        if (! is_string($key) || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            Guard::fail();
        }
        $work = [];
        foreach (['jobs' => 'id', 'job_batches' => 'id', 'failed_jobs' => 'id', 'cache' => 'key', 'cache_locks' => 'key'] as $table => $column) {
            $work[$table] = DB::table($table)->orderBy($column)->get()->map(fn ($row) => (array) $row)->all();
        }
        // Exclusive creation reserves this capture before any quarantine or database mutation.
        $this->persist($destination.'-work.box', $work, $key);
        $imports = $home.'/persistent/app/private/imports';
        if (is_dir($imports)) {
            Guard::path($imports, $profile['root']);
            if (! rename($imports, $profile['root'].'/evidence/quarantined-imports-'.$capture)) {
                Guard::fail();
            }
        }
        // One attempt: filesystem effects cannot safely be repeated by transaction retry.
        DB::connection()->transaction(function () use ($register, $work, $destination, $key): void {
            $passwords = app(SyntheticRecoveryService::class)->reconcile($register, $work);
            $this->persist($destination.'.box', $passwords, $key);
        }, 1);
        $this->writeNew($destination.'.json', json_encode([
            'capture_id' => $capture, 'operator' => $register['operator'], 'actor' => $register['actor'],
            'register_sha256' => hash('sha256', $registerJson), 'accounts_reconciled' => true,
            'case_changes_pending' => count($register['case_changes']), 'completed_at' => gmdate('c'),
        ], JSON_THROW_ON_ERROR));
    }

    protected function persist(string $path, array $data, string $key): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $this->writeNew($path, $nonce.sodium_crypto_secretbox(json_encode($data, JSON_THROW_ON_ERROR), $nonce, $key));
        $stored = file_get_contents($path);
        if (! is_string($stored) || strlen($stored) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
            || ($plain = sodium_crypto_secretbox_open(substr($stored, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($stored, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key)) === false
            || json_decode($plain, true, flags: JSON_THROW_ON_ERROR) !== $data) {
            Guard::fail();
        }
    }

    protected function writeNew(string $path, string $bytes): void
    {
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            Guard::fail();
        }
        try {
            $remaining = $bytes;
            while ($remaining !== '') {
                $written = fwrite($handle, $remaining);
                if ($written === false || $written === 0) {
                    Guard::fail();
                }
                $remaining = substr($remaining, $written);
            }
            $this->synchronize($handle);
        } finally {
            fclose($handle);
        }
        if (! hash_equals(hash('sha256', $bytes), hash_file('sha256', $path))) {
            Guard::fail();
        }
    }

    protected function synchronize($handle): void
    {
        if (! fflush($handle) || ! fsync($handle)) {
            Guard::fail();
        }
    }
}

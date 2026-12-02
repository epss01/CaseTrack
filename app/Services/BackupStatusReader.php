<?php

namespace App\Services;

use App\Support\Backup\BackupStatus;
use Throwable;

class BackupStatusReader
{
    public function read(): array
    {
        try {
            $path = config('backup.status_file');
            $keyPath = config('backup.public_key_file');
            $environment = config('backup.environment');
            if (! is_string($path) || $path === '' || ! is_string($keyPath) || $keyPath === '' || ! is_string($environment) || $environment === '') {
                return ['state' => 'unavailable'];
            }

            $key = @file_get_contents($keyPath, false, null, 0, 33);
            $envelope = @file_get_contents($path, false, null, 0, 65537);
            if (! is_string($key) || strlen($key) !== 32 || ! is_string($envelope) || strlen($envelope) > 65536) {
                return ['state' => 'unavailable'];
            }

            $now = now()->timestamp;
            $payload = BackupStatus::verify($envelope, $key, $environment, $now);
            $age = $now - strtotime($payload['checked_at']);
            $eventAges = [];
            foreach (['capture' => 'completed_at', 'copy' => 'verified_at', 'drill' => 'accepted_at', 'failure' => 'at'] as $event => $field) {
                $eventAges[$event.'_age_minutes'] = isset($payload[$event][$field])
                    ? (int) floor(($now - strtotime($payload[$event][$field])) / 60)
                    : null;
            }

            return $eventAges + [
                'state' => $age > 900 ? 'stale' : 'current',
                'checked_at' => $payload['checked_at'],
                'age_minutes' => (int) floor($age / 60),
                'capture_at' => $payload['capture']['completed_at'] ?? null,
                'copy_at' => $payload['copy']['verified_at'] ?? null,
                'drill_at' => $payload['drill']['accepted_at'] ?? null,
                'failure_at' => $payload['failure']['at'] ?? null,
                'failure' => match ($payload['failure']['code'] ?? null) {
                    'capture_failed' => 'Capture failed',
                    'encryption_failed' => 'Encryption failed',
                    'copy_failed' => 'Copy failed',
                    'restore_failed' => 'Restore drill failed',
                    'reconciliation_failed' => 'Reconciliation failed',
                    'check_failed' => 'Operator check failed',
                    default => null,
                },
            ];
        } catch (Throwable) {
            return ['state' => 'unavailable'];
        }
    }
}

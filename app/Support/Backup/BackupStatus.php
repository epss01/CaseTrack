<?php

namespace App\Support\Backup;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/** The operator and web reader share this dependency-free, signed status format. */
final class BackupStatus
{
    public const ENVIRONMENT = 'casetrack-synthetic-20261129';

    public static function sign(array $payload, string $secret): string
    {
        self::sodium();
        self::validate($payload, self::ENVIRONMENT, time());
        if (strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            throw new RuntimeException('Invalid status signing key.');
        }
        $json = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return json_encode(['payload' => base64_encode($json), 'signature' => base64_encode(sodium_crypto_sign_detached($json, $secret))], JSON_THROW_ON_ERROR);
    }

    public static function verify(string $envelope, string $publicKey, string $environment, ?int $now = null): array
    {
        self::sodium();
        try {
            $signed = json_decode($envelope, true, 16, JSON_THROW_ON_ERROR);
            self::keys($signed, ['payload', 'signature']);
            if (! is_string($signed['payload']) || ! is_string($signed['signature']) || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                throw new RuntimeException;
            }
            $json = base64_decode($signed['payload'], true);
            $signature = base64_decode($signed['signature'], true);
            if ($json === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($signature, $json, $publicKey)) {
                throw new RuntimeException;
            }
            $payload = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            self::validate($payload, $environment, $now ?? time());

            return $payload;
        } catch (\Throwable) {
            throw new RuntimeException('Backup status could not be confirmed.');
        }
    }

    private static function validate(mixed $p, string $environment, int $now): void
    {
        self::keys($p, ['version', 'environment', 'producer', 'sequence', 'result_id', 'checked_at', 'capture', 'copy', 'drill', 'failure']);
        if ($p['version'] !== 1 || $environment !== self::ENVIRONMENT || $p['environment'] !== $environment || $p['producer'] !== 'casetrack-operator' || ! is_int($p['sequence']) || $p['sequence'] < 1 || ! is_string($p['result_id']) || ! preg_match('/\A(?:[a-f0-9]{32}|[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12})\z/D', $p['result_id'])) {
            throw new RuntimeException('Invalid backup status.');
        }
        $checked = self::date($p['checked_at']);
        if ($checked > $now) {
            throw new RuntimeException('Invalid backup status time.');
        }
        foreach (['capture' => ['id', 'completed_at'], 'copy' => ['capture_id', 'verified_at'], 'drill' => ['capture_id', 'accepted_at'], 'failure' => ['id', 'at', 'code']] as $kind => $fields) {
            $event = $p[$kind];
            if ($event === null) {
                continue;
            }
            self::keys($event, $fields);
            if (! is_string($event[$fields[0]]) || ! preg_match('/\A[a-f0-9]{32}\z/D', $event[$fields[0]]) || self::date($event[$fields[1]]) > $checked) {
                throw new RuntimeException('Invalid backup status event.');
            }
            if ($kind === 'failure' && ! in_array($event['code'], ['capture_failed', 'encryption_failed', 'copy_failed', 'restore_failed', 'reconciliation_failed', 'check_failed'], true)) {
                throw new RuntimeException('Invalid backup status failure.');
            }
        }
        if ($p['capture'] !== null) {
            foreach (['copy' => 'verified_at', 'drill' => 'accepted_at'] as $kind => $field) {
                if ($p[$kind] !== null && $p[$kind]['capture_id'] === $p['capture']['id'] && self::date($p[$kind][$field]) < self::date($p['capture']['completed_at'])) {
                    throw new RuntimeException('Invalid backup event order.');
                }
            }
        }
        if ($p['copy'] !== null && $p['drill'] !== null && $p['copy']['capture_id'] === $p['drill']['capture_id'] && self::date($p['drill']['accepted_at']) < self::date($p['copy']['verified_at'])) {
            throw new RuntimeException('Invalid backup event order.');
        }
    }

    private static function keys(mixed $value, array $keys): void
    {
        if (! is_array($value) || count($value) !== count($keys) || array_diff($keys, array_keys($value))) {
            throw new RuntimeException('Invalid backup status fields.');
        }
    }

    private static function date(mixed $value): int
    {
        if (! is_string($value)) {
            throw new RuntimeException('Invalid backup status time.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i:s\Z') !== $value) {
            throw new RuntimeException('Invalid backup status time.');
        }

        return $date->getTimestamp();
    }

    private static function sodium(): void
    {
        if (! extension_loaded('sodium')) {
            throw new RuntimeException('Backup status verification is unavailable.');
        }
    }
}

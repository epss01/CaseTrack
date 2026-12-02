<?php

namespace CaseTrack\Backup;

use RuntimeException;

/** Validate generated configuration before any copied application can bootstrap. */
final class SyntheticConfiguration
{
    public static function cachePaths(string $home): void
    {
        Guard::path($home, Profile::root());
        foreach (['release/bootstrap/cache', 'persistent/framework/views', 'persistent/framework/sessions', 'persistent/framework/cache/data', 'persistent/logs', 'persistent/app/public'] as $suffix) {
            $directory = Guard::path($home.'/'.$suffix, Profile::root(), false);
            if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
                throw new RuntimeException('check_failed');
            }
            Guard::path($directory, Profile::root());
        }
        foreach (['APP_CONFIG_CACHE' => 'synthetic-config.php', 'APP_ROUTES_CACHE' => 'synthetic-routes.php', 'APP_EVENTS_CACHE' => 'synthetic-events.php', 'APP_SERVICES_CACHE' => 'services.php', 'APP_PACKAGES_CACHE' => 'packages.php'] as $name => $file) {
            $value = $home.'/persistent/framework/'.$file;
            if (in_array($name, ['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_EVENTS_CACHE'], true) && file_exists($value)) {
                throw new RuntimeException('check_failed');
            }
            putenv($name.'='.$value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }

    public static function apply(string $bytes, array $profile, string $side, string $release): void
    {
        self::validate($bytes, $profile, $side);
        foreach (glob($release.'/config/*.php') as $file) {
            preg_match_all('/env\([\'\"]([A-Z0-9_]+)[\'\"]/', file_get_contents($file), $matches);
            foreach ($matches[1] as $name) {
                putenv($name);
                unset($_ENV[$name], $_SERVER[$name]);
            }
        }
        foreach (explode("\n", trim($bytes)) as $line) {
            [$name, $value] = explode('=', $line, 2);
            putenv($name.'='.$value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }

    public static function validate(string $bytes, array $profile, string $side): void
    {
        if (! in_array($side, ['source', 'target'], true)) {
            throw new RuntimeException('check_failed');
        }
        $values = [];
        foreach (explode("\n", trim($bytes)) as $line) {
            if (! preg_match('/^([A-Z_]+)=([^\r\n]*)$/D', $line, $match) || isset($values[$match[1]])) {
                throw new RuntimeException('check_failed');
            }
            $values[$match[1]] = $match[2];
        }
        $expected = ['APP_NAME' => 'CaseTrack', 'APP_ENV' => 'testing', 'APP_DEBUG' => 'false',
            'APP_URL' => 'http://127.0.0.1:8098', 'LOG_CHANNEL' => 'null', 'DB_CONNECTION' => 'mysql',
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $profile[$side]['port'],
            'DB_DATABASE' => $profile[$side]['database'], 'DB_USERNAME' => 'casetrack_app',
            'DB_PASSWORD' => $profile['application'][$side.'_password'], 'SESSION_DRIVER' => 'database',
            'SESSION_COOKIE' => 'synthetic_session', 'SESSION_SECURE_COOKIE' => 'false',
            'CACHE_STORE' => 'database', 'DB_CACHE_LOCK_TABLE' => 'cache_locks',
            'QUEUE_CONNECTION' => 'database', 'FILESYSTEM_DISK' => 'local', 'MAIL_MAILER' => 'array',
            'BROADCAST_CONNECTION' => 'null', 'BCRYPT_ROUNDS' => '4',
            'BACKUP_STATUS_ENVIRONMENT' => $profile['environment'],
            'BACKUP_STATUS_FILE' => $profile['root'].'/status/state.json',
            'BACKUP_STATUS_PUBLIC_KEY_FILE' => $profile['root'].'/keys-recovery/status.public'];
        $key = $values['APP_KEY'] ?? '';
        unset($values['APP_KEY']);
        ksort($values);
        ksort($expected);
        if ($values !== $expected || ! str_starts_with($key, 'base64:') || strlen(base64_decode(substr($key, 7), true) ?: '') !== 32) {
            throw new RuntimeException('check_failed');
        }
    }
}

<?php

declare(strict_types=1);

$caPath = realpath(__DIR__.'/../deployment/certs/survey-ca.pem');
if ($caPath === false || ! is_readable($caPath)) {
    fwrite(STDERR, "Survey database CA certificate is missing or unreadable.\n");
    exit(1);
}

$dbHost = getenv('DB_HOST');
if ($dbHost === false || trim($dbHost) === '') {
    fwrite(STDERR, "Survey database host (DB_HOST) is not configured for Preview migrations.\n");
    exit(1);
}

putenv('MYSQL_ATTR_SSL_CA='.$caPath);
$_ENV['MYSQL_ATTR_SSL_CA'] = $caPath;
$_SERVER['MYSQL_ATTR_SSL_CA'] = $caPath;

$exitCode = 0;
passthru(
    escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../artisan').' migrate --force --ansi',
    $exitCode
);

exit($exitCode);

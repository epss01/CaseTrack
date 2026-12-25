<?php

// Standalone: do not bootstrap Laravel, load its environment or connect for offline commands.
require_once __DIR__.'/Operator.php';

use CaseTrack\Backup\Guard;
use CaseTrack\Backup\Profile;
use CaseTrack\Backup\RecoverySet;
use CaseTrack\Backup\StatusStore;

$profile = null;
$command = $argv[1] ?? '';
set_error_handler(static function (): never {
    throw new RuntimeException('Operator check failed.');
});
try {
    if (PHP_SAPI !== 'cli' || ! in_array($command, ['init-baseline', 'check', 'capture', 'copy', 'restore', 'inspect'], true) || count($argv) !== (in_array($command, ['check', 'capture'], true) ? 3 : 4)) {
        Guard::fail();
    }
    $profile = Profile::load($argv[2]);
    switch ($command) {
        case 'init-baseline':
            StatusStore::bootstrap($profile, ['version' => 1, 'environment' => $profile['environment'], 'producer' => 'casetrack-operator', 'sequence' => 1, 'result_id' => bin2hex(random_bytes(16)), 'checked_at' => gmdate('Y-m-d\TH:i:s\Z'), 'capture' => null, 'copy' => null, 'drill' => null, 'failure' => null], $argv[3]);
            break;
        case 'check':
            RecoverySet::check($profile);
            break;
        case 'capture':
            $result = RecoverySet::capture($profile);
            break;
        case 'copy':
            $result = RecoverySet::copy($profile, $argv[3]);
            break;
        case 'restore':
            $result = RecoverySet::restore($profile, $argv[3]);
            break;
        case 'inspect':
            $result = RecoverySet::inspect($profile, $argv[3]);
            break;
    }
    echo json_encode(['result' => 'passed', 'command' => $command, 'capture_id' => $result['id'] ?? null], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
} catch (Throwable) {
    $code = match ($command) {
        'capture' => 'capture_failed',
        'copy' => 'copy_failed',
        'restore', 'inspect' => 'restore_failed',
        default => 'check_failed',
    };
    if ($profile !== null && $command !== 'init-baseline') {
        try {
            StatusStore::publish($profile, StatusStore::result($profile, ['failure' => ['id' => bin2hex(random_bytes(16)), 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'code' => $code]]));
        } catch (Throwable) {
            // A missing/corrupt state is deliberately never bootstrapped by error handling.
        }
    }
    fwrite(STDERR, json_encode(['result' => 'failed', 'code' => $code], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}

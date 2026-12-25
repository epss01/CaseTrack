<?php

// Subprocess-only filesystem redirection: the fixed production profile never reaches retained files.

namespace CaseTrack\Backup {
    function fixturePath(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $logical = Profile::root();
        $physical = $GLOBALS['statusFixture'];
        if ($path === $logical || str_starts_with($path, $logical.'/')) {
            return $physical.substr($path, strlen($logical));
        }
        if ($path === $physical || str_starts_with($path, $physical.'/')) {
            return $path;
        }
        throw new \RuntimeException('Unexpected fixture path.');
    }

    function file_exists($path): bool
    {
        return \file_exists(fixturePath($path));
    }
    function is_link($path): bool
    {
        return \is_link(fixturePath($path));
    }
    function is_file($path): bool
    {
        return \is_file(fixturePath($path));
    }
    function realpath($path): string|false
    {
        $real = \realpath(fixturePath($path));

        return $real === false ? false : Profile::root().substr(str_replace('\\', '/', $real), strlen($GLOBALS['statusFixture']));
    }
    function file_get_contents($path): string|false
    {
        return \file_get_contents(fixturePath($path));
    }
    function fopen($path, $mode)
    {
        return \fopen(fixturePath($path), $mode);
    }
    function hash_file($algorithm, $path): string|false
    {
        return \hash_file($algorithm, fixturePath($path));
    }
    function rename($from, $to): bool
    {
        return \rename(fixturePath($from), fixturePath($to));
    }
}

namespace {
    use App\Support\Backup\BackupStatus;
    use CaseTrack\Backup\Crypto;
    use CaseTrack\Backup\Profile;
    use CaseTrack\Backup\RecoverySet;
    use CaseTrack\Backup\StatusStore;
    use CaseTrack\Backup\SyntheticReconciliation;

    require dirname(__DIR__, 2).'/deployment/SyntheticReconciliation.php';

    function fixtureAssert(bool $condition): void
    {
        if (! $condition) {
            throw new RuntimeException('Disposable status assertion failed.');
        }
    }

    $scenario = $argv[1];
    $GLOBALS['statusFixture'] = str_replace('\\', '/', $argv[2]).'/status-'.$scenario;
    $physical = $GLOBALS['statusFixture'];
    fixtureAssert(! file_exists($physical));
    mkdir($physical, 0700);
    $logical = Profile::root();
    foreach (['evidence', 'status', 'staging', 'separate-copy', 'failure-probes', 'keys-primary', 'keys-recovery'] as $directory) {
        mkdir($physical.'/'.$directory);
    }
    $pair = sodium_crypto_sign_keypair();
    file_put_contents($physical.'/keys-primary/status.secret', sodium_crypto_sign_secretkey($pair));
    file_put_contents($physical.'/keys-recovery/status.public', sodium_crypto_sign_publickey($pair));
    file_put_contents($physical.'/keys-recovery/backup.key', random_bytes(32));
    $profile = [
        'version' => 1, 'environment' => BackupStatus::ENVIRONMENT, 'root' => $logical,
        'source' => ['host' => '127.0.0.1', 'port' => 3318, 'database' => 'casetrack_backup_source', 'user' => 'root', 'password' => '', 'pid' => 100],
        'target' => ['host' => '127.0.0.1', 'port' => 3319, 'database' => 'casetrack_backup_restore', 'user' => 'root', 'password' => '', 'pid' => 101],
        'application' => ['user' => 'casetrack_app', 'source_password' => str_repeat('a', 48), 'target_password' => str_repeat('b', 48)],
        'tools' => ['dump' => 'C:/xampp/mysql/bin/mysqldump.exe', 'client' => 'C:/xampp/mysql/bin/mysql.exe'],
        'source_release' => $logical.'/source-app/release', 'source_config' => $logical.'/source-app/config', 'source_files' => $logical.'/source-app/persistent',
        'keys' => ['primary' => $logical.'/keys-primary/backup.key', 'recovery' => $logical.'/keys-recovery/backup.key', 'signing' => $logical.'/keys-primary/status.secret', 'public' => $logical.'/keys-recovery/status.public'],
    ];
    Profile::validate($profile);
    $time = gmdate('Y-m-d\TH:i:s\Z', time() - 60);
    $payload = [
        'version' => 1, 'environment' => BackupStatus::ENVIRONMENT, 'producer' => 'casetrack-operator',
        'sequence' => 1, 'result_id' => str_repeat('a', 32), 'checked_at' => $time,
        'capture' => ['id' => str_repeat('b', 32), 'completed_at' => $time],
        'copy' => ['capture_id' => str_repeat('c', 32), 'verified_at' => $time],
        'drill' => ['capture_id' => str_repeat('c', 32), 'accepted_at' => $time], 'failure' => null,
    ];
    foreach (['capture' => 'staging', 'copy' => 'separate-copy'] as $kind => $folder) {
        $id = $kind === 'capture' ? $payload[$kind]['id'] : $payload[$kind]['capture_id'];
        $base = $physical.'/'.$folder.'/'.$id;
        mkdir($base);
        file_put_contents($base.'/plain', 'disposable synthetic backup');
        Crypto::encrypt($base.'/plain', $base.'/recovery.ctbk', file_get_contents($physical.'/keys-recovery/backup.key'));
        $receipt = $payload[$kind] + [($kind === 'capture' ? 'artifact_sha256' : 'sha256') => hash_file('sha256', $base.'/recovery.ctbk')];
        file_put_contents($base.($kind === 'capture' ? '/capture.json' : '/verified.json'), json_encode($receipt));
    }
    $state = $physical.'/status/state.json';
    file_put_contents($state, BackupStatus::sign($payload, sodium_crypto_sign_secretkey($pair)));
    if ($scenario === 'missing') {
        unlink($state);
    } elseif ($scenario === 'corrupt') {
        file_put_contents($state, '{synthetic corrupt state');
    } elseif ($scenario === 'unwritable') {
        mkdir($physical.'/status/operator.lock');
    }
    $before = is_file($state) ? file_get_contents($state) : null;
    $warnings = 0;
    $previous = static function () use (&$warnings): bool {
        $warnings++;

        return false;
    };
    set_error_handler($previous);
    ob_start();
    $passed = SyntheticReconciliation::execute(static function () use ($scenario): void {
        // Simulate Laravel replacing the entry point's warning handler during bootstrap.
        set_error_handler(static fn (): bool => false);
        if ($scenario !== 'success') {
            throw new RuntimeException('must never expose this private exception');
        }
    }, $profile);
    $output = ob_get_clean();
    $restored = set_error_handler($previous);
    fixtureAssert($restored === $previous);
    restore_error_handler();
    restore_error_handler();
    fixtureAssert($output === '' && $warnings === 0);
    fixtureAssert($passed === ($scenario === 'success'));
    if (in_array($scenario, ['retained', 'success'], true)) {
        $result = StatusStore::read($profile);
        fixtureAssert($result['drill'] === $payload['drill']);
        if ($scenario === 'retained') {
            fixtureAssert($result['failure']['code'] === 'reconciliation_failed');
            $failure = $result['failure'];
            $result = RecoverySet::check($profile);
            fixtureAssert($result['failure'] === $failure);
        } else {
            fixtureAssert($result === $payload);
        }
        foreach (['capture', 'copy', 'drill'] as $kind) {
            fixtureAssert($result[$kind] === $payload[$kind]);
        }
    } else {
        fixtureAssert((is_file($state) ? file_get_contents($state) : null) === $before);
        fixtureAssert(glob($physical.'/evidence/status-baseline-*.json') === []);
    }
    echo "passed\n";
}

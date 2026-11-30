<?php

// This operator-only entry point verifies the restore before Laravel can load configuration.
use CaseTrack\Backup\Guard;
use CaseTrack\Backup\Profile;
use CaseTrack\Backup\SyntheticConfiguration;
use CaseTrack\Backup\SyntheticReconciliation;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/backup/Operator.php';
require __DIR__.'/SyntheticConfiguration.php';
require __DIR__.'/SyntheticReconciliation.php';

$profile = null;
$passed = SyntheticReconciliation::execute(function () use ($argv, &$profile): void {
    if (PHP_SAPI !== 'cli' || count($argv) !== 2 || ! extension_loaded('sodium')) {
        throw new RuntimeException('check_failed');
    }
    $profile = Profile::load($argv[1]);
    Profile::connect($profile, 'target');
    $receipt = Guard::json(Guard::path($profile['root'].'/restore-db/restored-capture.json', $profile['root']));
    $capture = Guard::id($receipt['capture_id']);
    $home = Guard::path($profile['root'].'/restore-app/'.$capture, $profile['root']);
    $registerPath = Guard::path($profile['root'].'/evidence/security-register.json', $profile['root']);
    $envelope = Guard::json($registerPath);
    Guard::keys($envelope, ['payload', 'signature']);
    $json = base64_decode($envelope['payload'], true);
    $signature = base64_decode($envelope['signature'], true);
    $public = file_get_contents($profile['keys']['public']);
    if (! is_string($json) || ! is_string($signature) || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
        || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
        || ! sodium_crypto_sign_verify_detached($signature, 'CaseTrack recovery register v1:'.$json, $public)) {
        throw new RuntimeException('check_failed');
    }
    $register = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    Guard::keys($register, ['version', 'environment', 'operator', 'actor', 'complete', 'unknown_changes', 'capture_id', 'accounts', 'case_changes']);
    if ($register['version'] !== 1 || $register['capture_id'] !== $capture || ! is_array($register['case_changes'])) {
        throw new RuntimeException('check_failed');
    }
    SyntheticReconciliation::assertUnattempted($profile, $capture);
    // Only explicitly approved target connection values may differ from captured config.
    $envPath = Guard::path($home.'/config/synthetic.env', $profile['root']);
    $env = file_get_contents($envPath);
    SyntheticConfiguration::validate($env, $profile, 'source');
    foreach (['APP_ENV=testing', 'DB_HOST=127.0.0.1', 'DB_DATABASE=casetrack_backup_source', 'DB_PORT=3318', 'LOG_CHANNEL=null', 'MAIL_MAILER=array'] as $required) {
        if (! in_array($required, explode("\n", $env), true)) {
            throw new RuntimeException('check_failed');
        }
    }
    $env = str_replace(['DB_DATABASE=casetrack_backup_source', 'DB_PORT=3318', 'DB_PASSWORD='.$profile['application']['source_password']], ['DB_DATABASE=casetrack_backup_restore', 'DB_PORT=3319', 'DB_PASSWORD='.$profile['application']['target_password']], $env);
    SyntheticConfiguration::validate($env, $profile, 'target');
    if (file_exists($home.'/config/restored.env')) {
        if (! hash_equals(hash('sha256', $env), hash_file('sha256', $home.'/config/restored.env'))) {
            throw new RuntimeException('check_failed');
        }
    } else {
        Guard::writeNew($home.'/config/restored.env', $env);
    }
    require $home.'/release/vendor/autoload.php';
    SyntheticConfiguration::apply($env, $profile, 'target', $home.'/release');
    SyntheticConfiguration::cachePaths($home);
    $app = require $home.'/release/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix('C:/');
    $app->useEnvironmentPath($home.'/config');
    $app->loadEnvironmentFrom('restored.env');
    $app->useStoragePath($home.'/persistent');
    $app->make(Kernel::class)->bootstrap();
    (new SyntheticReconciliation)->reconcile($profile, $home, $capture, $register, $json);
    echo "Synthetic account reconciliation completed; case reconciliation and acceptance remain required.\n";
}, $profile);
if (! $passed) {
    fwrite(STDERR, "Synthetic recovery refused or failed; keep the target isolated.\n");
    exit(1);
}

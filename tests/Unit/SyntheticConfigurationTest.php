<?php

namespace Tests\Unit;

use CaseTrack\Backup\SyntheticConfiguration;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__.'/../../deployment/SyntheticConfiguration.php';
require_once __DIR__.'/../../deployment/backup/Operator.php';

class SyntheticConfigurationTest extends TestCase
{
    public function test_foreign_cache_environment_cannot_override_the_isolated_paths(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Windows-only synthetic application bootstrap.');
        }
        $home = 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129/failure-probes/cache-'.bin2hex(random_bytes(8));
        mkdir($home, 0700, true);
        file_put_contents($home.'/poison.php', '<?php throw new RuntimeException("Foreign cache loaded.");');
        $names = ['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_EVENTS_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE'];
        $previous = [];
        foreach ($names as $name) {
            $previous[$name] = [getenv($name), $_SERVER[$name] ?? null, $_ENV[$name] ?? null];
            putenv($name.'='.$home.'/poison.php');
            $_SERVER[$name] = $home.'/poison.php';
            $_ENV[$name] = $home.'/poison.php';
        }
        try {
            SyntheticConfiguration::cachePaths($home);
            $this->assertDirectoryExists($home.'/persistent/framework/views');
            $this->assertDirectoryExists($home.'/release/bootstrap/cache');
            $app = new Application(dirname(__DIR__, 2));
            $app->addAbsoluteCachePathPrefix('C:/');
            $this->assertSame($home.'/persistent/framework/synthetic-config.php', $app->getCachedConfigPath());
            $this->assertSame($home.'/persistent/framework/synthetic-routes.php', $app->getCachedRoutesPath());
            $this->assertSame($home.'/persistent/framework/synthetic-events.php', $app->getCachedEventsPath());
            $this->assertSame($home.'/persistent/framework/services.php', $app->getCachedServicesPath());
            $this->assertSame($home.'/persistent/framework/packages.php', $app->getCachedPackagesPath());
            $this->assertFalse($app->configurationIsCached());
        } finally {
            foreach ($previous as $name => [$putenv, $server, $env]) {
                putenv($putenv === false ? $name : $name.'='.$putenv);
                unset($_SERVER[$name], $_ENV[$name]);
                if ($server !== null) {
                    $_SERVER[$name] = $server;
                }
                if ($env !== null) {
                    $_ENV[$name] = $env;
                }
            }
        }
    }

    private function fixture(): array
    {
        $root = 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129';
        $profile = ['root' => $root, 'environment' => 'casetrack-synthetic-20261129', 'application' => ['user' => 'casetrack_app', 'source_password' => 'synthetic-test-only', 'target_password' => 'synthetic-target-only'], 'source' => ['port' => 3318, 'database' => 'casetrack_backup_source'], 'target' => ['port' => 3319, 'database' => 'casetrack_backup_restore']];
        $env = "APP_NAME=CaseTrack\nAPP_ENV=testing\nAPP_DEBUG=false\nAPP_KEY=base64:".base64_encode(random_bytes(32))."\nAPP_URL=http://127.0.0.1:8098\nLOG_CHANNEL=null\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3318\nDB_DATABASE=casetrack_backup_source\nDB_USERNAME=root\nDB_PASSWORD=synthetic-test-only\nSESSION_DRIVER=database\nSESSION_COOKIE=synthetic_session\nSESSION_SECURE_COOKIE=false\nCACHE_STORE=database\nDB_CACHE_LOCK_TABLE=cache_locks\nQUEUE_CONNECTION=database\nFILESYSTEM_DISK=local\nMAIL_MAILER=array\nBROADCAST_CONNECTION=null\nBCRYPT_ROUNDS=4\nBACKUP_STATUS_ENVIRONMENT=casetrack-synthetic-20261129\nBACKUP_STATUS_FILE=$root/status/state.json\nBACKUP_STATUS_PUBLIC_KEY_FILE=$root/keys-recovery/status.public\n";

        return [str_replace('DB_USERNAME=root', 'DB_USERNAME=casetrack_app', $env), $profile];
    }

    public function test_only_connection_changes_are_required_for_the_restored_configuration(): void
    {
        [$env, $profile] = $this->fixture();
        SyntheticConfiguration::validate($env, $profile, 'source');
        $target = str_replace(['DB_PORT=3318', 'DB_DATABASE=casetrack_backup_source', 'DB_PASSWORD=synthetic-test-only'], ['DB_PORT=3319', 'DB_DATABASE=casetrack_backup_restore', 'DB_PASSWORD=synthetic-target-only'], $env);
        SyntheticConfiguration::validate($target, $profile, 'target');
        $this->assertSame(explode("\n", $env)[3], explode("\n", $target)[3]);
    }

    public function test_unsafe_or_ambiguous_configuration_is_refused_before_boot(): void
    {
        [$env, $profile] = $this->fixture();
        foreach ([str_replace('DB_PORT=3318', 'DB_PORT=3307', $env), str_replace('APP_ENV=testing', 'APP_ENV=production', $env), str_replace('APP_DEBUG=false', 'APP_DEBUG=true', $env), str_replace('MAIL_MAILER=array', 'MAIL_MAILER=smtp', $env), str_replace('SESSION_DRIVER=database', 'SESSION_DRIVER=redis', $env), $env."DB_URL=mysql://external\n", $env."DB_HOST=external\n", preg_replace('/APP_KEY=[^\n]+/', 'APP_KEY=invalid', $env)] as $unsafe) {
            try {
                SyntheticConfiguration::validate($unsafe, $profile, 'source');
                $this->fail('Unsafe synthetic configuration accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('check_failed', $error->getMessage());
            }
        }
    }
}

<?php

namespace Tests\Unit;

use CaseTrack\Backup\Guard;
use CaseTrack\Backup\Profile;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

require_once __DIR__.'/../../deployment/backup/Operator.php';
define('CASETRACK_DRILL_FUNCTIONS_ONLY', true);
require_once __DIR__.'/../Acceptance/BackupRecoveryDrill.php';

class BackupPreparationGuardTest extends TestCase
{
    public function test_connected_foreign_servers_and_exited_owned_processes_are_refused_before_mutation(): void
    {
        foreach ([['skip_dns' => 1, 'port' => 3307, 'datadir' => DRILL_ROOT.'/source-db/data/', 'pidfile' => DRILL_ROOT.'/source-db/server.pid'], ['skip_dns' => 1, 'port' => 3318, 'datadir' => DRILL_ROOT.'/restore-db/data/', 'pidfile' => DRILL_ROOT.'/source-db/server.pid'], ['skip_dns' => 1, 'port' => 3318, 'datadir' => DRILL_ROOT.'/source-db/data/', 'pidfile' => DRILL_ROOT.'/restore-db/server.pid'], ['skip_dns' => 1, 'port' => 3318, 'datadir' => DRILL_ROOT.'/source-db/data/', 'pidfile' => DRILL_ROOT.'/source-db/server.pid', 'running' => false], ['skip_dns' => 0, 'port' => 3318, 'datadir' => DRILL_ROOT.'/source-db/data/', 'pidfile' => DRILL_ROOT.'/source-db/server.pid']] as $server) {
            $statement = $this->createMock(PDOStatement::class);
            $statement->method('fetch')->willReturn($server);
            $pdo = $this->createMock(PDO::class);
            $pdo->method('query')->willReturn($statement);
            $pdo->expects($this->never())->method('exec');
            $process = $this->createMock(Process::class);
            $process->method('isRunning')->willReturn($server['running'] ?? true);
            try {
                \drillOwnedServerIdentity($pdo, $process, 'source');
                $this->fail('Foreign server accepted.');
            } catch (RuntimeException $error) {
                $this->assertSame('Bootstrap refuses a foreign database server.', $error->getMessage());
            }
        }
    }

    public function test_existing_junction_is_refused_before_creating_children(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Windows junction regression.');
        }
        $directory = Profile::root().'/failure-probes/junction-'.bin2hex(random_bytes(8));
        mkdir($directory.'/target', 0700, true);
        $result = Guard::process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-Command', 'New-Item -ItemType Junction -Path \''.$directory.'/linked\' -Target \''.$directory.'/target\' -ErrorAction Stop | Out-Null']);
        $this->assertSame(0, $result['code']);
        try {
            Guard::path($directory.'/linked/child', Profile::root(), false);
            mkdir($directory.'/linked/child');
            $this->fail('Linked preparation root accepted.');
        } catch (RuntimeException) {
            $this->assertDirectoryDoesNotExist($directory.'/target/child');
        }
    }
}

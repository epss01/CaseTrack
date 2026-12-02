<?php

// Synthetic only. No development environment, database, logs or private files are read.
use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\AccountCredentialService;
use App\Services\SyntheticRecoveryService;
use CaseTrack\Backup\Crypto;
use CaseTrack\Backup\Guard;
use CaseTrack\Backup\Profile;
use CaseTrack\Backup\RecoverySet;
use CaseTrack\Backup\StatusStore;
use CaseTrack\Backup\SyntheticConfiguration;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

const DRILL_ROOT = 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129';
const DRILL_ENV = 'casetrack-synthetic-20261129';

function drillAssert(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function drillWrite(string $path, string $data): void
{
    Guard::writeNew($path, $data);
}

function drillProcess(array $args, ?string $input = null, int $timeout = 300): Process
{
    $process = new Process($args, dirname(__DIR__, 2), null, $input, $timeout);
    $process->run();
    drillAssert($process->isSuccessful(), 'Synthetic process failed; inspect protected diagnostics.');

    return $process;
}

function drillRemoveEmptyInstallerDatabase(PDO $pdo): void
{
    $databases = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
    if (in_array('test', $databases, true)) {
        drillAssert((int) $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='test'")->fetchColumn() === 0, 'Installer test database is not empty.');
        $pdo->exec('DROP DATABASE `test`');
    }
}

function drillOwnedServerIdentity(PDO $pdo, Process $process, string $side): void
{
    $directory = DRILL_ROOT.'/'.$side.'-db';
    $port = $side === 'source' ? 3318 : 3319;
    $actual = $pdo->query('SELECT @@port AS port, @@datadir AS datadir, @@pid_file AS pidfile, @@skip_name_resolve AS skip_dns')->fetch(PDO::FETCH_ASSOC);
    drillAssert($process->isRunning() && (int) $actual['skip_dns'] === 1 && (int) $actual['port'] === $port && strcasecmp(rtrim(str_replace('\\', '/', $actual['datadir']), '/'), $directory.'/data') === 0 && strcasecmp(str_replace('\\', '/', $actual['pidfile']), $directory.'/server.pid') === 0, 'Bootstrap refuses a foreign database server.');
    $pid = (int) trim(file_get_contents($directory.'/server.pid'));
    $startedPid = $process->getPid();
    drillAssert($pid > 0 && is_int($startedPid) && $startedPid > 0, 'Bootstrap process has no live identity.');
    // Symfony's Windows command wrapper is an ancestor of the actual server.
    $command = '$first=Get-CimInstance Win32_Process -Filter "ProcessId = '.$pid.'"; $node=$first; $ancestry=@(); for($i=0; $i -lt 8 -and $node; $i++) { $ancestry += [int]$node.ProcessId; if($node.ProcessId -eq '.$startedPid.') { break }; $node=Get-CimInstance Win32_Process -Filter ("ProcessId = " + $node.ParentProcessId) }; @{ExecutablePath=$first.ExecutablePath; CommandLine=$first.CommandLine; Ancestry=$ancestry} | ConvertTo-Json -Compress';
    $identity = Guard::process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $command]);
    $details = json_decode($identity['output'], true);
    drillAssert($identity['code'] === 0 && is_array($details) && in_array($startedPid, $details['Ancestry'] ?? [], true) && strcasecmp(str_replace('\\', '/', $details['ExecutablePath'] ?? ''), 'C:/xampp/mysql/bin/mysqld.exe') === 0 && str_contains(str_replace('\\', '/', $details['CommandLine'] ?? ''), $directory.'/my.ini'), 'Bootstrap process identity differs.');
}

function drillPublishAcceptance(array $profile, string $id, array $report): void
{
    RecoverySet::check($profile);
    drillWrite(DRILL_ROOT.'/evidence/accepted.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    StatusStore::publish($profile, StatusStore::result($profile, ['drill' => ['capture_id' => $id, 'accepted_at' => $report['accepted_at']]]));
}

function drillBoot(string $side): mixed
{
    drillAssert(in_array($side, ['source', 'restore'], true), 'Invalid application identity.');
    $home = DRILL_ROOT.'/'.$side.'-app';
    if ($side === 'restore') {
        $receipt = json_decode(file_get_contents(DRILL_ROOT.'/restore-db/restored-capture.json'), true, flags: JSON_THROW_ON_ERROR);
        drillAssert(preg_match('/^[a-f0-9]{32}$/D', $receipt['capture_id']) === 1, 'Wrong restored capture.');
        $home .= '/'.$receipt['capture_id'];
    }
    $base = $home.'/release';
    require $base.'/deployment/backup/Operator.php';
    require dirname(__DIR__, 2).'/deployment/SyntheticConfiguration.php';
    $profile = Profile::load(DRILL_ROOT.'/evidence/profile.json');
    Profile::connect($profile, $side === 'source' ? 'source' : 'target');
    SyntheticConfiguration::apply(file_get_contents($home.'/config/'.($side === 'source' ? 'synthetic.env' : 'restored.env')), $profile, $side === 'source' ? 'source' : 'target', $base);
    require $base.'/vendor/autoload.php';
    SyntheticConfiguration::cachePaths($home);
    $app = require $base.'/bootstrap/app.php';
    $app->addAbsoluteCachePathPrefix('C:/');
    $app->useEnvironmentPath($home.'/config');
    $app->loadEnvironmentFrom($side === 'source' ? 'synthetic.env' : 'restored.env');
    $app->useStoragePath($home.'/persistent');
    $app->make(Kernel::class)->bootstrap();
    drillAssert(config('app.env') === 'testing' && config('app.debug') === false, 'Unsafe synthetic configuration.');
    drillAssert(config('database.connections.mysql.port') == ($side === 'source' ? 3318 : 3319), 'Wrong database port.');
    drillAssert(config('database.connections.mysql.database') === 'casetrack_backup_'.($side === 'source' ? 'source' : 'restore'), 'Wrong database identity.');
    drillAssert(config('mail.default') === 'array' && in_array(config('broadcasting.default'), [null, 'null'], true), 'Outbound integration configured.');

    return $app;
}

function drillWorker(array $job): array
{
    $app = drillBoot($job['side']);
    if ($job['operation'] === 'prepare') {
        drillAssert($job['side'] === 'source' && DB::select('SHOW TABLES') === [], 'Only empty synthetic source may migrate.');
        $operator = json_decode(file_get_contents(DRILL_ROOT.'/evidence/profile.json'), true, flags: JSON_THROW_ON_ERROR);
        config(['database.connections.mysql.username' => 'root', 'database.connections.mysql.password' => $operator['source']['password']]);
        DB::purge('mysql');
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => 'RoleSeeder', '--force' => true]);
        DB::transaction(function () use ($job) {
            foreach (['admin' => 'Admin', 'supervisor' => 'Supervisor', 'supervisor-stable' => 'Supervisor', 'investigator-a' => 'Investigator', 'investigator-b' => 'Investigator', 'departing' => 'Investigator'] as $name => $role) {
                $user = User::factory()->withRole($role)->create(['username' => 'drill-'.$name, 'password' => $job['password'], 'first_name' => 'Synthetic', 'last_name' => $name]);
                DB::transaction(fn () => AuditLog::record($user, null, AuditLog::ACTION_ACCOUNT_CREATED, $user));
            }
            $owner = User::where('username', 'drill-investigator-a')->firstOrFail();
            for ($i = 0; $i < 3; $i++) {
                DB::transaction(function () use ($owner, $i) {
                    $case = CaseModel::factory()->assignedTo($owner)->create(['docket_no' => 'SYNTHETIC-'.($i + 1), 'case_title' => 'Synthetic recovery fixture '.($i + 1), 'status' => CaseModel::STATUS_DOCKETED]);
                    CaseTimeline::factory()->create(['case_id' => $case->id]);
                    if ($i === 1) {
                        $case->victims()->createMany([['name' => 'Synthetic person A', 'status' => 'Injured', 'sector' => 'Student'], ['name' => 'Synthetic person B', 'status' => 'Injured', 'sector' => 'Student']]);
                        $case->respondents()->create(['name' => 'Synthetic respondent']);
                        $case->complainants()->create(['name' => 'Synthetic complainant']);
                    }
                    AuditLog::record($owner, $case, AuditLog::ACTION_CREATE);
                    if ($i === 2) {
                        $case->delete();
                        AuditLog::record($owner, $case, AuditLog::ACTION_DELETE);
                    }
                });
            }
            DB::table('jobs')->insert(['queue' => 'default', 'payload' => json_encode(['synthetic' => true]), 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
            DB::table('cache')->insert(['key' => 'synthetic', 'value' => serialize('quarantined'), 'expiration' => time() + 3600]);
        });
        $marker = random_bytes(32);
        file_put_contents(DRILL_ROOT.'/source-app/config/key-probe.json', json_encode(['ciphertext' => app('encrypter')->encryptString(base64_encode($marker)), 'digest' => hash('sha256', $marker)], JSON_THROW_ON_ERROR));
        drillWrite(DRILL_ROOT.'/evidence/key-probe.sha256', hash('sha256', $marker));

        return ['prepared' => true];
    }
    if ($job['operation'] === 'http') {
        $app->make(ExceptionHandler::class)->reportable(function (Throwable $error) use ($job) {
            $messages = [];
            for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
                $message = $cause instanceof QueryException ? 'Database query failed.' : $cause->getMessage();
                foreach ([config('app.key'), config('database.connections.mysql.password'), $job['data']['password'] ?? null] as $secret) {
                    if (is_string($secret) && $secret !== '') {
                        $message = str_replace($secret, '[redacted]', $message);
                    }
                }
                $messages[] = ['class' => $cause::class, 'message' => $message, 'file' => $cause->getFile(), 'line' => $cause->getLine()];
            }
            file_put_contents(DRILL_ROOT.'/evidence/rendering-error.json', json_encode($messages, JSON_THROW_ON_ERROR));

            return false;
        });
        $method = strtoupper($job['method'] ?? 'GET');
        $data = $job['data'] ?? [];
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && ! array_key_exists('_submission_id', $data)) {
            $data['_submission_id'] = (string) Str::uuid();
        }
        $request = Request::create('http://127.0.0.1:8098'.$job['uri'], $method, $data, $job['cookies'] ?? [], [], ['HTTP_ACCEPT' => $job['accept'] ?? 'text/html', 'REMOTE_ADDR' => '127.0.0.1']);
        $kernel = $app->make(HttpKernel::class);
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);
        $cookies = $job['cookies'] ?? [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie->getValue();
        }

        return ['status' => $response->getStatusCode(), 'location' => $response->headers->get('Location'), 'cookies' => $cookies, 'body' => $response->getContent()];
    }
    if ($job['operation'] === 'prepare-passwords') {
        drillAssert($job['side'] === 'source' && User::count() === 6 && User::where('username', 'not like', 'drill-%')->doesntExist() && User::where('is_active', false)->doesntExist(), 'Password preparation refuses a changed fixture.');
        $actor = User::where('username', 'drill-admin')->firstOrFail();
        foreach (User::orderBy('id')->get() as $user) {
            app(AccountCredentialService::class)->resetPassword($actor, $user, $job['password']);
        }

        return ['prepared_credentials' => true];
    }
    if ($job['operation'] === 'key-check') {
        $probe = json_decode(file_get_contents($app->environmentPath().'/key-probe.json'), true, flags: JSON_THROW_ON_ERROR);
        $marker = base64_decode(app('encrypter')->decryptString($probe['ciphertext']), true);
        drillAssert(hash_equals(trim(file_get_contents(DRILL_ROOT.'/evidence/key-probe.sha256')), hash('sha256', $marker)), 'Original APP_KEY probe failed.');
        try {
            (new Encrypter(random_bytes(32), 'AES-256-CBC'))->decryptString($probe['ciphertext']);
            throw new RuntimeException('Wrong APP_KEY was accepted.');
        } catch (DecryptException) {
        }

        return ['original_key_verified' => true, 'wrong_key_rejected' => true];
    }
    if ($job['operation'] === 'snapshot') {
        $snapshot = [];
        foreach (DB::select('SHOW FULL TABLES') as $table) {
            $values = array_values((array) $table);
            $name = $values[0];
            drillAssert((bool) preg_match('/^[a-z_]+$/D', $name), 'Unexpected table identifier.');
            $rows = array_map(fn ($row) => (array) $row, DB::select('SELECT * FROM `'.$name.'`'));
            usort($rows, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
            $snapshot[$name] = $rows;
        }
        ksort($snapshot);

        return $snapshot;
    }
    if ($job['operation'] === 'accounts') {
        return User::with('role')->orderBy('id')->get()->map(fn ($user) => ['id' => $user->id, 'username' => $user->username, 'is_active' => $user->is_active, 'role' => $user->role->role_name])->all();
    }
    if ($job['operation'] === 'reconcile-rollback') {
        $before = DB::table('users')->orderBy('id')->get()->toJson();
        $auditCount = DB::table('audit_logs')->count();
        $work = [];
        foreach (['jobs' => 'id', 'job_batches' => 'id', 'failed_jobs' => 'id', 'cache' => 'key', 'cache_locks' => 'key'] as $table => $key) {
            $work[$table] = DB::table($table)->orderBy($key)->get()->map(fn ($row) => (array) $row)->all();
        }
        $envelope = json_decode(file_get_contents(DRILL_ROOT.'/evidence/security-register.json'), true, flags: JSON_THROW_ON_ERROR);
        $register = json_decode(base64_decode($envelope['payload']), true, flags: JSON_THROW_ON_ERROR);
        AuditLog::creating(function ($audit) {
            if ($audit->action_performed === AuditLog::ACTION_RECOVERY_RECONCILED) {
                throw new RuntimeException('Synthetic transactional audit failure.');
            }
        });
        $failed = false;
        try {
            app(SyntheticRecoveryService::class)->reconcile($register, $work);
        } catch (RuntimeException) {
            $failed = true;
        }
        drillAssert($failed && $before === DB::table('users')->orderBy('id')->get()->toJson() && $auditCount === DB::table('audit_logs')->count(), 'Recovery audit failure did not roll back account state.');
        $register['unknown_changes'] = true;
        try {
            app(SyntheticRecoveryService::class)->reconcile($register, $work);
            throw new LogicException('Unknown security changes accepted.');
        } catch (RuntimeException) {
        }

        return ['audit_rollback' => true, 'unknown_changes_refused' => true];
    }
    if ($job['operation'] === 'case') {
        return CaseModel::where('docket_no', 'SYNTHETIC-1')->firstOrFail()->getAttributes();
    }
    throw new RuntimeException('Unknown synthetic operation.');
}

if (defined('CASETRACK_DRILL_FUNCTIONS_ONLY')) {
    return;
}

if (($argv[1] ?? '') === '--worker') {
    try {
        $job = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
        echo json_encode(drillWorker($job), JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        file_put_contents(DRILL_ROOT.'/evidence/worker-error.txt', $e::class.': '.$e->getMessage()."\n".$e->getTraceAsString());
        fwrite(STDERR, "Synthetic worker failed; protected diagnostics retained.\n");
        exit(1);
    }
    exit;
}

require dirname(__DIR__, 2).'/vendor/autoload.php';
require_once dirname(__DIR__, 2).'/deployment/backup/Operator.php';

function drillCall(array $job): array
{
    return json_decode(drillProcess([PHP_BINARY, '-d', 'extension=php_sodium.dll', __FILE__, '--worker'], json_encode($job, JSON_THROW_ON_ERROR))->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

function drillCopyTree(string $source, string $destination): void
{
    drillAssert(! is_link($source), 'Linked release path rejected.');
    $original = realpath($source);
    drillAssert($original !== false && strcasecmp(str_replace('\\', '/', $original), str_replace('\\', '/', $source)) === 0, 'Reparse release path rejected.');
    if (is_file($source)) {
        drillAssert(copy($source, $destination), 'Release copy failed.');

        return;
    }
    drillAssert(mkdir($destination), 'Release directory creation failed.');
    foreach (new DirectoryIterator($source) as $item) {
        if ($item->isDot() || ($destination === DRILL_ROOT.'/source-app/release/bootstrap' && $item->getFilename() === 'cache')) {
            continue;
        }
        drillCopyTree($item->getPathname(), $destination.'/'.$item->getFilename());
    }
}

$newGeneration = ($argv[1] ?? '') === '--new-approved-generation';
$repairSourcePreparation = ($argv[1] ?? '') === '--repair-approved-source-preparation';
$resumeCapture = ($argv[1] ?? '') === '--resume-approved-capture';
$resumePreparation = ($argv[1] ?? '') === '--resume-approved-preparation' || $repairSourcePreparation || $resumeCapture;
if (($argv[1] ?? '') !== '--execute-approved-synthetic' && ! $resumePreparation && ! $newGeneration) {
    fwrite(STDERR, "Usage: php -d extension=php_sodium.dll tests/Acceptance/BackupRecoveryDrill.php --execute-approved-synthetic\n");
    exit(1);
}

Guard::path(DRILL_ROOT, str_replace('\\', '/', dirname(DRILL_ROOT, 2)), false);
Guard::path(DRILL_ROOT.'/failure-probes', str_replace('\\', '/', dirname(DRILL_ROOT, 2)), false);
if (! $resumePreparation && ! $newGeneration) {
    if (is_dir(DRILL_ROOT)) {
        drillAssert(array_diff(scandir(DRILL_ROOT), ['.', '..', 'failure-probes']) === [], 'Approved drill resources already exist; refuse reuse.');
    } else {
        drillAssert(mkdir(DRILL_ROOT, 0700, true), 'Unable to create disposable root.');
    }
    $identity = trim(drillProcess(['whoami', '/user', '/fo', 'csv', '/nh'])->getOutput());
    drillAssert(preg_match('/S-1-5-[0-9-]+/', $identity, $sid) === 1, 'Cannot determine operator identity.');
    drillProcess(['icacls', DRILL_ROOT, '/inheritance:r', '/grant:r', '*'.$sid[0].':(OI)(CI)F', '*S-1-5-18:(OI)(CI)F', '*S-1-5-32-544:(OI)(CI)F']);
    foreach (['source-db', 'restore-db', 'source-app', 'restore-app', 'staging', 'separate-copy', 'keys-primary', 'keys-recovery', 'evidence', 'status', 'failure-probes'] as $directory) {
        if ($directory !== 'failure-probes' || ! is_dir(DRILL_ROOT.'/'.$directory)) {
            drillAssert(mkdir(DRILL_ROOT.'/'.$directory), 'Disposable directory creation failed.');
        }
    }
    drillWrite(DRILL_ROOT.'/evidence/operator-identity.txt', $identity);
    drillWrite(DRILL_ROOT.'/evidence/approval.json', json_encode(['environment' => DRILL_ENV, 'approved' => '2026-11-29', 'source_port' => 3318, 'restore_port' => 3319, 'scope' => 'disposable synthetic only'], JSON_THROW_ON_ERROR));
}
if ($newGeneration) {
    $previous = Profile::load(DRILL_ROOT.'/evidence/profile.json');
    StatusStore::read($previous);
    drillAssert(hash_equals(trim(file_get_contents(DRILL_ROOT.'/evidence/operator-identity.txt')), trim(drillProcess(['whoami', '/user', '/fo', 'csv', '/nh'])->getOutput())), 'Generation operator differs.');
    foreach (['source-db', 'restore-db', 'source-app', 'restore-app'] as $directory) {
        drillAssert(! file_exists(DRILL_ROOT.'/'.$directory) && ! is_link(DRILL_ROOT.'/'.$directory), 'New generation refuses existing app/database resources.');
    }
    $history = DRILL_ROOT.'/evidence/drill-history-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4));
    drillAssert(mkdir($history), 'Cannot preserve previous drill evidence.');
    foreach (['profile.json', 'key-probe.sha256', 'security-register.json', 'accepted.json', 'refused-source-profile.json', 'rendered-backup-status.html'] as $name) {
        $path = DRILL_ROOT.'/evidence/'.$name;
        if (file_exists($path)) {
            Guard::path($path, DRILL_ROOT);
            drillAssert(rename($path, $history.'/'.$name), 'Cannot preserve previous evidence.');
        }
    }
    foreach (['source-db', 'restore-db', 'source-app', 'restore-app'] as $directory) {
        drillAssert(mkdir(DRILL_ROOT.'/'.$directory), 'Cannot create disposable generation directory.');
    }
}
$servers = [];
$started = microtime(true);
try {
    $repo = str_replace('\\', '/', dirname(__DIR__, 2));
    if ($resumePreparation) {
        require_once $repo.'/deployment/backup/Operator.php';
        $preparedProfile = json_decode(file_get_contents(DRILL_ROOT.'/evidence/profile.json'), true, flags: JSON_THROW_ON_ERROR);
        drillAssert($preparedProfile['root'] === DRILL_ROOT && $preparedProfile['environment'] === DRILL_ENV && $preparedProfile['source']['port'] === 3318 && $preparedProfile['target']['port'] === 3319, 'Preparation identity differs.');
        if (! isset($preparedProfile['application'])) {
            $preparedProfile['application'] = ['user' => 'casetrack_app', 'source_password' => bin2hex(random_bytes(24)), 'target_password' => bin2hex(random_bytes(24))];
            $preparedEnv = file_get_contents(DRILL_ROOT.'/source-app/config/synthetic.env');
            $preparedEnv = str_replace(['DB_USERNAME=root', 'DB_PASSWORD='.$preparedProfile['source']['password']], ['DB_USERNAME=casetrack_app', 'DB_PASSWORD='.$preparedProfile['application']['source_password']], $preparedEnv);
            file_put_contents(DRILL_ROOT.'/source-app/config/synthetic.env', $preparedEnv);
            file_put_contents(DRILL_ROOT.'/evidence/profile.json', json_encode($preparedProfile, JSON_THROW_ON_ERROR));
        }
        $profile = Profile::load(DRILL_ROOT.'/evidence/profile.json');
        drillAssert(hash_equals(trim(file_get_contents(DRILL_ROOT.'/evidence/operator-identity.txt')), trim(drillProcess(['whoami', '/user', '/fo', 'csv', '/nh'])->getOutput())), 'Preparation operator differs.');
        drillAssert(($resumeCapture || array_diff(scandir(DRILL_ROOT.'/staging'), ['.', '..']) === []) && ! file_exists(DRILL_ROOT.'/restore-db/restored-capture.json'), 'Continuation refuses an imported restore target.');
        foreach (['source' => 'source', 'restore' => 'target'] as $side => $keyName) {
            $port = $profile[$keyName]['port'];
            $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, 1);
            drillAssert($socket === false, 'Refusing occupied preparation port.');
            $process = new Process(['C:/xampp/mysql/bin/mysqld.exe', '--defaults-file='.DRILL_ROOT.'/'.$side.'-db/my.ini'], null, null, null, null);
            $process->start();
            $servers[$side] = $process;
            $pdo = null;
            for ($attempt = 0; $attempt < 100; $attempt++) {
                try {
                    $pdo = new PDO('mysql:host=127.0.0.1;port='.$port.';dbname='.$profile[$keyName]['database'], 'root', $profile[$keyName]['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    break;
                } catch (PDOException) {
                    try {
                        $bootstrap = new PDO('mysql:host=127.0.0.1;port='.$port.';dbname='.$profile[$keyName]['database'], 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                        drillOwnedServerIdentity($bootstrap, $process, $side);
                        $actualData = str_replace('\\', '/', $bootstrap->query('SELECT @@datadir')->fetchColumn());
                        drillAssert(rtrim($actualData, '/') === DRILL_ROOT.'/'.$side.'-db/data' && $bootstrap->query('SHOW TABLES')->fetchAll() === [], 'Bootstrap repair refuses an unknown or populated server.');
                        foreach ($bootstrap->query("SELECT Host FROM mysql.user WHERE User='root'")->fetchAll(PDO::FETCH_COLUMN) as $host) {
                            drillAssert(in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', strtolower(gethostname())], true), 'Unexpected synthetic root host.');
                            // Hostname accounts are inactive under the required skip-name-resolve setting.
                            if (strcasecmp($host, gethostname()) === 0) {
                                continue;
                            }
                            $bootstrap->exec("ALTER USER 'root'@".$bootstrap->quote($host).' IDENTIFIED BY '.$bootstrap->quote($profile[$keyName]['password']));
                        }
                        $bootstrap = null;
                    } catch (PDOException) {
                    }
                    usleep(100000);
                }
            }
            drillAssert($pdo instanceof PDO, 'Continuation could not connect with the protected synthetic operator credentials.');
            drillOwnedServerIdentity($pdo, $process, $side);
            $tables = $pdo->query('SHOW TABLES')->fetchAll();
            if ($tables !== [] && $side === 'source' && $repairSourcePreparation) {
                $actualData = str_replace('\\', '/', $pdo->query('SELECT @@datadir')->fetchColumn());
                drillAssert(rtrim($actualData, '/') === DRILL_ROOT.'/source-db/data' && (int) $pdo->query('SELECT @@port')->fetchColumn() === 3318 && $pdo->query('SELECT DATABASE()')->fetchColumn() === 'casetrack_backup_source', 'Source cleanup identity differs.');
                drillAssert((int) $pdo->query("SELECT COUNT(*) FROM users WHERE username NOT LIKE 'drill-%'")->fetchColumn() === 0 && (int) $pdo->query("SELECT COUNT(*) FROM cases WHERE docket_no NOT LIKE 'SYNTHETIC-%'")->fetchColumn() === 0, 'Source cleanup refuses unknown fixture records.');
                drillWrite(DRILL_ROOT.'/evidence/source-preparation-cleanup-'.bin2hex(random_bytes(6)).'.json', json_encode(['environment' => DRILL_ENV, 'reason' => 'failed synthetic seed before any backup capture', 'tables' => count($tables), 'at' => gmdate('c')], JSON_THROW_ON_ERROR));
                $pdo->exec('DROP DATABASE `casetrack_backup_source`');
                $pdo->exec('CREATE DATABASE `casetrack_backup_source` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo->exec('USE `casetrack_backup_source`');
            }
            drillAssert(($side === 'source' && $resumeCapture) || $pdo->query('SHOW TABLES')->fetchAll() === [], 'Continuation requires the original empty synthetic databases.');
            drillRemoveEmptyInstallerDatabase($pdo);
            $pdo->exec("CREATE USER IF NOT EXISTS 'casetrack_app'@'127.0.0.1' IDENTIFIED BY ".$pdo->quote($profile['application'][$keyName.'_password']));
            $pdo->exec('GRANT SELECT, INSERT, UPDATE, DELETE ON `'.$profile[$keyName]['database']."`.* TO 'casetrack_app'@'127.0.0.1'");
            $pid = (int) trim(file_get_contents(DRILL_ROOT.'/'.$side.'-db/server.pid'));
            $marker = json_decode(file_get_contents(DRILL_ROOT.'/'.$side.'-db/synthetic-marker.json'), true, flags: JSON_THROW_ON_ERROR);
            drillAssert($marker['pid'] === $profile[$keyName]['pid'] && $marker['environment'] === DRILL_ENV && $marker['role'] === $keyName, 'Original preparation marker differs.');
            $marker['pid'] = $pid;
            $profile[$keyName]['pid'] = $pid;
            file_put_contents(DRILL_ROOT.'/'.$side.'-db/synthetic-marker.json', json_encode($marker, JSON_THROW_ON_ERROR));
            $pdo = null;
        }
        file_put_contents(DRILL_ROOT.'/evidence/profile.json', json_encode($profile, JSON_THROW_ON_ERROR));
        foreach (['deployment/SyntheticConfiguration.php', 'deployment/SyntheticReconciliation.php', 'deployment/reconcile-synthetic.php', 'deployment/backup/Operator.php', 'app/Support/Backup/BackupStatus.php', 'app/Services/SyntheticRecoveryService.php'] as $relative) {
            drillAssert(copy($repo.'/'.$relative, DRILL_ROOT.'/source-app/release/'.$relative), 'Preparation correction copy failed.');
        }
        $key = file_get_contents(DRILL_ROOT.'/keys-recovery/backup.key');
        $signing = sodium_crypto_sign_keypair_from_secretkey_and_publickey(file_get_contents(DRILL_ROOT.'/keys-primary/status.secret'), file_get_contents(DRILL_ROOT.'/keys-recovery/status.public'));
    } else {
        $application = ['user' => 'casetrack_app', 'source_password' => bin2hex(random_bytes(24)), 'target_password' => bin2hex(random_bytes(24))];
        foreach (['source' => 3318, 'restore' => 3319] as $side => $port) {
            $socket = @stream_socket_client('tcp://127.0.0.1:'.$port, $error, $message, 1);
            drillAssert($socket === false, 'Approved port is occupied.');
            $data = DRILL_ROOT.'/'.$side.'-db/data';
            drillProcess(['C:/xampp/mysql/bin/mysql_install_db.exe', '--datadir='.$data, '--port='.$port], timeout: 120);
            $config = "[mysqld]\nbasedir=C:/xampp/mysql\ndatadir=$data\nport=$port\nbind-address=127.0.0.1\nskip-name-resolve\nevent-scheduler=OFF\nlocal-infile=0\nsecure-file-priv=NULL\npid-file=".DRILL_ROOT.'/'.$side."-db/server.pid\nlog-error=".DRILL_ROOT.'/'.$side."-db/server-error.log\n";
            drillWrite(DRILL_ROOT.'/'.$side.'-db/my.ini', $config);
            $process = new Process(['C:/xampp/mysql/bin/mysqld.exe', '--defaults-file='.DRILL_ROOT.'/'.$side.'-db/my.ini'], null, null, null, null);
            $process->start();
            $servers[$side] = $process;
            $pdo = null;
            for ($attempt = 0; $attempt < 100; $attempt++) {
                try {
                    $pdo = new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4", 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    break;
                } catch (PDOException) {
                    usleep(100000);
                }
            }
            drillAssert($pdo instanceof PDO, 'Disposable MariaDB did not start.');
            drillOwnedServerIdentity($pdo, $process, $side);
            $password = bin2hex(random_bytes(24));
            foreach ($pdo->query("SELECT Host FROM mysql.user WHERE User='root'")->fetchAll(PDO::FETCH_COLUMN) as $host) {
                drillAssert(in_array(strtolower($host), ['localhost', '127.0.0.1', '::1', strtolower(gethostname())], true), 'Unexpected synthetic root host.');
                // Hostname accounts are inactive under the required skip-name-resolve setting.
                if (strcasecmp($host, gethostname()) === 0) {
                    continue;
                }
                $pdo->exec("ALTER USER 'root'@".$pdo->quote($host).' IDENTIFIED BY '.$pdo->quote($password));
            }
            $database = 'casetrack_backup_'.($side === 'source' ? 'source' : 'restore');
            $pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            drillRemoveEmptyInstallerDatabase($pdo);
            $appSide = $side === 'source' ? 'source' : 'target';
            $pdo->exec("CREATE USER 'casetrack_app'@'127.0.0.1' IDENTIFIED BY ".$pdo->quote($application[$appSide.'_password']));
            $pdo->exec('GRANT SELECT, INSERT, UPDATE, DELETE ON `'.$database."`.* TO 'casetrack_app'@'127.0.0.1'");
            $pid = (int) trim(file_get_contents(DRILL_ROOT.'/'.$side.'-db/server.pid'));
            drillWrite(DRILL_ROOT.'/'.$side.'-db/synthetic-marker.json', json_encode(['environment' => DRILL_ENV, 'role' => $side === 'source' ? 'source' : 'target', 'pid' => $pid, 'port' => $port, 'database' => $database, 'datadir' => $data], JSON_THROW_ON_ERROR));
            drillWrite(DRILL_ROOT.'/'.$side.'-db/client.cnf', "[client]\nhost=127.0.0.1\nport=$port\nuser=root\npassword=$password\nprotocol=tcp\ndefault-character-set=utf8mb4\n");
            $dbProfiles[$side === 'source' ? 'source' : 'target'] = ['host' => '127.0.0.1', 'port' => $port, 'database' => $database, 'user' => 'root', 'password' => $password, 'pid' => $pid];
            $pdo = null;
        }
        echo "Prepared two isolated MariaDB processes.\n";
        $repo = str_replace('\\', '/', dirname(__DIR__, 2));
        mkdir(DRILL_ROOT.'/source-app/release');
        foreach (['app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'vendor', 'deployment'] as $directory) {
            if ($directory === 'public') {
                mkdir(DRILL_ROOT.'/source-app/release/public');
                foreach (new DirectoryIterator($repo.'/public') as $item) {
                    if (! $item->isDot() && ! in_array($item->getFilename(), ['hot', 'storage'], true)) {
                        drillCopyTree($item->getPathname(), DRILL_ROOT.'/source-app/release/public/'.$item->getFilename());
                    }
                }
            } elseif ($directory === 'database') {
                mkdir(DRILL_ROOT.'/source-app/release/database');
                foreach (['factories', 'migrations', 'seeders'] as $item) {
                    drillCopyTree($repo.'/database/'.$item, DRILL_ROOT.'/source-app/release/database/'.$item);
                }
            } elseif ($directory === 'deployment') {
                mkdir(DRILL_ROOT.'/source-app/release/deployment');
                foreach (['backup', 'reconcile-synthetic.php', 'SyntheticConfiguration.php', 'SyntheticReconciliation.php'] as $item) {
                    if (file_exists($repo.'/deployment/'.$item)) {
                        drillCopyTree($repo.'/deployment/'.$item, DRILL_ROOT.'/source-app/release/deployment/'.$item);
                    }
                }
            } else {
                drillCopyTree($repo.'/'.$directory, DRILL_ROOT.'/source-app/release/'.$directory);
            }
        }
        foreach (['artisan', 'composer.json', 'composer.lock', 'package-lock.json'] as $file) {
            drillCopyTree($repo.'/'.$file, DRILL_ROOT.'/source-app/release/'.$file);
        }
        mkdir(DRILL_ROOT.'/source-app/release/bootstrap/cache');
        mkdir(DRILL_ROOT.'/source-app/config');
        foreach (['app/private/imports', 'app/public', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $directory) {
            mkdir(DRILL_ROOT.'/source-app/persistent/'.$directory, 0700, true);
        }
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $password = $application['source_password'];
        $env = "APP_NAME=CaseTrack\nAPP_ENV=testing\nAPP_DEBUG=false\nAPP_KEY=$appKey\nAPP_URL=http://127.0.0.1:8098\nLOG_CHANNEL=null\nDB_CONNECTION=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3318\nDB_DATABASE=casetrack_backup_source\nDB_USERNAME=root\nDB_PASSWORD=$password\nSESSION_DRIVER=database\nSESSION_COOKIE=synthetic_session\nSESSION_SECURE_COOKIE=false\nCACHE_STORE=database\nDB_CACHE_LOCK_TABLE=cache_locks\nQUEUE_CONNECTION=database\nFILESYSTEM_DISK=local\nMAIL_MAILER=array\nBROADCAST_CONNECTION=null\nBCRYPT_ROUNDS=4\nBACKUP_STATUS_ENVIRONMENT=".DRILL_ENV."\nBACKUP_STATUS_FILE=".DRILL_ROOT."/status/state.json\nBACKUP_STATUS_PUBLIC_KEY_FILE=".DRILL_ROOT."/keys-recovery/status.public\n";
        $env = str_replace('DB_USERNAME=root', 'DB_USERNAME=casetrack_app', $env);
        drillWrite(DRILL_ROOT.'/source-app/config/synthetic.env', $env);
        drillWrite(DRILL_ROOT.'/source-app/persistent/app/private/required.txt', 'Synthetic persistent recovery file.');
        drillWrite(DRILL_ROOT.'/source-app/persistent/app/private/imports/pending.csv', "synthetic,quarantine\n");
        drillWrite(DRILL_ROOT.'/source-app/config/service-inventory.json', json_encode(['synthetic' => true, 'event_scheduler' => 'OFF', 'web' => 'not running during capture', 'workers' => [], 'schedulers' => [], 'external_stores' => [], 'tls' => 'synthetic loopback HTTP; office HTTPS components require operator provision'], JSON_THROW_ON_ERROR));
        if ($newGeneration) {
            $key = StatusStore::key($previous, 'primary');
            drillAssert(hash_equals($key, StatusStore::key($previous, 'recovery')), 'Independent encryption key copies differ.');
            $signing = sodium_crypto_sign_keypair_from_secretkey_and_publickey(StatusStore::key($previous, 'signing'), StatusStore::key($previous, 'public'));
        } else {
            $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
            drillWrite(DRILL_ROOT.'/keys-primary/backup.key', $key);
            drillWrite(DRILL_ROOT.'/keys-recovery/backup.key', $key);
            $signing = sodium_crypto_sign_keypair();
            drillWrite(DRILL_ROOT.'/keys-primary/status.secret', sodium_crypto_sign_secretkey($signing));
            drillWrite(DRILL_ROOT.'/keys-recovery/status.public', sodium_crypto_sign_publickey($signing));
        }
        $profile = ['version' => 1, 'environment' => DRILL_ENV, 'root' => DRILL_ROOT, 'application' => $application] + $dbProfiles + ['tools' => ['dump' => 'C:/xampp/mysql/bin/mysqldump.exe', 'client' => 'C:/xampp/mysql/bin/mysql.exe'], 'source_release' => DRILL_ROOT.'/source-app/release', 'source_config' => DRILL_ROOT.'/source-app/config', 'source_files' => DRILL_ROOT.'/source-app/persistent', 'keys' => ['primary' => DRILL_ROOT.'/keys-primary/backup.key', 'recovery' => DRILL_ROOT.'/keys-recovery/backup.key', 'signing' => DRILL_ROOT.'/keys-primary/status.secret', 'public' => DRILL_ROOT.'/keys-recovery/status.public']];
        drillWrite(DRILL_ROOT.'/evidence/profile.json', json_encode($profile, JSON_THROW_ON_ERROR));
    }
    $initialPassword = bin2hex(random_bytes(20));
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    drillWrite(DRILL_ROOT.'/evidence/initial-password-'.bin2hex(random_bytes(6)).'.box', $nonce.sodium_crypto_secretbox($initialPassword, $nonce, $key));
    drillCall(['side' => 'source', 'operation' => $resumeCapture ? 'prepare-passwords' : 'prepare', 'password' => $initialPassword]);
    echo "Prepared synthetic release, accounts, cases, files and original key probe.\n";
    require_once $repo.'/deployment/backup/Operator.php';
    $profile = Profile::load(DRILL_ROOT.'/evidence/profile.json');
    $initial = ['version' => 1, 'environment' => DRILL_ENV, 'producer' => 'casetrack-operator', 'sequence' => 1, 'result_id' => bin2hex(random_bytes(16)), 'checked_at' => gmdate('Y-m-d\TH:i:s\Z'), 'capture' => null, 'copy' => null, 'drill' => null, 'failure' => null];
    if ($resumeCapture || $newGeneration) {
        StatusStore::read($profile);
    } else {
        StatusStore::bootstrap($profile, $initial, DRILL_ROOT.'/evidence/approval.json');
    }
    $cookies = [];
    $accounts = drillCall(['side' => 'source', 'operation' => 'accounts']);
    $byName = array_column($accounts, null, 'username');
    foreach ($accounts as $account) {
        $response = drillCall(['side' => 'source', 'operation' => 'http', 'method' => 'POST', 'uri' => '/login', 'data' => ['username' => $account['username'], 'password' => $initialPassword, 'remember' => 1]]);
        drillAssert($response['status'] === 302 && str_ends_with($response['location'], '/home'), 'Synthetic initial authentication failed.');
        $cookies[$account['username']] = $response['cookies'];
    }
    $baselineCase = drillCall(['side' => 'source', 'operation' => 'case']);
    $baselineData = array_intersect_key($baselineCase, array_flip(['case_title', 'incident_details', 'source_info', 'status', 'complexity_weight', 'lock_version']));
    $baselineData['source_info'] = 'Synthetic pre-backup submission';
    $baselineResponse = drillCall(['side' => 'source', 'operation' => 'http', 'method' => 'PUT', 'uri' => '/cases/'.$baselineCase['id'], 'data' => $baselineData, 'cookies' => $cookies['drill-investigator-a']]);
    drillAssert($baselineResponse['status'] === 302, 'Pre-backup audited submission failed.');
    $baseline = drillCall(['side' => 'source', 'operation' => 'snapshot']);
    if (isset($baseline['submission_receipts'])) {
        drillAssert(count($baseline['submission_receipts']) === 1, 'Completed submission receipt missing from capture baseline.');
    }
    $captureStart = microtime(true);
    $captured = RecoverySet::capture($profile);
    $captureSeconds = microtime(true) - $captureStart;
    $id = $captured['id'];
    $probeRoot = DRILL_ROOT.'/failure-probes/drill-'.$id;
    drillAssert(mkdir($probeRoot), 'Cannot create generation failure probes.');
    $copy = RecoverySet::copy($profile, $id);
    $lastVerifiedHash = hash_file('sha256', $copy['artifact']);
    echo "Captured and separately verified the encrypted synthetic recovery set.\n";
    foreach (['wrong-key', 'tamper', 'truncation'] as $failure) {
        $artifact = file_get_contents($copy['artifact']);
        if ($failure === 'tamper') {
            $offset = (int) floor(strlen($artifact) / 2);
            $artifact[$offset] = chr(ord($artifact[$offset]) ^ 1);
        } elseif ($failure === 'truncation') {
            $artifact = substr($artifact, 0, -5);
        }
        $path = $probeRoot.'/'.$failure.'.ctbk';
        drillWrite($path, $artifact);
        $failed = false;
        try {
            Crypto::verify($path, $failure === 'wrong-key' ? random_bytes(32) : $key);
        } catch (Throwable) {
            $failed = true;
        }
        drillAssert($failed, 'Invalid encrypted artifact accepted.');
    }
    drillAssert(rename(DRILL_ROOT.'/keys-primary/backup.key', $probeRoot.'/unavailable-primary.key'), 'Unable to isolate primary key.');
    try {
        Crypto::verify($copy['artifact'], file_get_contents(DRILL_ROOT.'/keys-recovery/backup.key'));
    } finally {
        rename($probeRoot.'/unavailable-primary.key', DRILL_ROOT.'/keys-primary/backup.key');
    }
    $oldEnvelope = file_get_contents(DRILL_ROOT.'/status/state.json');
    RecoverySet::check($profile);
    $failed = false;
    try {
        StatusStore::ingest($profile, $oldEnvelope);
    } catch (Throwable) {
        $failed = true;
    }
    drillAssert($failed, 'Replayed status superseded trusted state.');
    $currentEnvelope = file_get_contents(DRILL_ROOT.'/status/state.json');
    StatusStore::ingest($profile, $currentEnvelope);
    drillAssert(rename(DRILL_ROOT.'/status/state.json', $probeRoot.'/missing-state.json'), 'Unable to probe missing replay state.');
    try {
        $failed = false;
        try {
            StatusStore::ingest($profile, $currentEnvelope);
        } catch (Throwable) {
            $failed = true;
        }
        drillAssert($failed, 'Missing trusted replay state was automatically initialized.');
    } finally {
        rename($probeRoot.'/missing-state.json', DRILL_ROOT.'/status/state.json');
    }
    $adminCookies = $cookies['drill-admin'];
    $request = fn (string $uri, array $data, array $jar, string $side = 'source') => drillCall(['side' => $side, 'operation' => 'http', 'method' => 'PUT', 'uri' => $uri, 'data' => $data, 'cookies' => $jar]);
    drillAssert($request('/admin/users/'.$byName['drill-departing']['id'].'/active', ['is_active' => 0], $adminCookies)['status'] === 302, 'Synthetic deactivation failed.');
    $sourcePdo = Profile::connect($profile, 'source');
    $investigatorRole = (int) $sourcePdo->query("SELECT id FROM roles WHERE role_name='Investigator'")->fetchColumn();
    drillAssert($request('/admin/users/'.$byName['drill-supervisor']['id'].'/role', ['role_id' => $investigatorRole], $adminCookies)['status'] === 302, 'Synthetic role change failed.');
    $postPassword = bin2hex(random_bytes(20));
    drillAssert($request('/admin/users/'.$byName['drill-investigator-b']['id'].'/password', ['password' => $postPassword, 'password_confirmation' => $postPassword], $adminCookies)['status'] === 302, 'Synthetic password reset failed.');
    $case = drillCall(['side' => 'source', 'operation' => 'case']);
    $casePayload = ['case_title' => 'Synthetic authorized post-backup correction', 'incident_details' => $case['incident_details'], 'source_info' => $case['source_info'], 'status' => $case['status'], 'complexity_weight' => $case['complexity_weight'], 'lock_version' => $case['lock_version']];
    drillAssert($request('/cases/'.$case['id'], $casePayload, $cookies['drill-investigator-a'])['status'] === 302, 'Synthetic post-backup case edit failed.');
    $postCase = drillCall(['side' => 'source', 'operation' => 'case']);
    drillAssert($postCase['case_title'] === $casePayload['case_title'] && $postCase['lock_version'] === $case['lock_version'] + 1, 'Synthetic post-backup case edit was not stored.');
    $register = ['version' => 1, 'environment' => DRILL_ENV, 'operator' => 'synthetic-operator', 'actor' => 'drill-admin', 'complete' => true, 'unknown_changes' => false, 'capture_id' => $id, 'accounts' => drillCall(['side' => 'source', 'operation' => 'accounts']), 'case_changes' => [['case_id' => $case['id'], 'before' => $case, 'after' => $postCase]]];
    $registerJson = json_encode($register, JSON_THROW_ON_ERROR);
    drillWrite(DRILL_ROOT.'/evidence/security-register.json', json_encode(['payload' => base64_encode($registerJson), 'signature' => base64_encode(sodium_crypto_sign_detached('CaseTrack recovery register v1:'.$registerJson, sodium_crypto_sign_secretkey($signing)))], JSON_THROW_ON_ERROR));
    $sourcePdo = null;
    $servers['source']->stop(5);
    unset($servers['source']);
    $recoveryStart = microtime(true);
    $restored = RecoverySet::restore($profile, $id);
    $targetPdo = Profile::connect($profile, 'target');
    $targetRows = [];
    foreach ($baseline as $table => $rows) {
        $actual = $targetPdo->query('SELECT * FROM `'.$table.'`')->fetchAll(PDO::FETCH_ASSOC);
        $canonical = fn ($row) => array_map(fn ($value) => $value === null ? null : (string) $value, $row);
        $actual = array_map($canonical, $actual);
        $rows = array_map($canonical, $rows);
        usort($actual, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
        usort($rows, fn ($a, $b) => strcmp(json_encode($a), json_encode($b)));
        drillAssert(json_encode($actual) === json_encode($rows), 'Restored records differ from captured baseline.');
        $targetRows[$table] = count($actual);
    }
    $failed = false;
    try {
        RecoverySet::restore($profile, $id);
    } catch (Throwable) {
        $failed = true;
    }
    drillAssert($failed, 'Nonempty restore target accepted.');
    $restoredEnv = str_replace(['DB_DATABASE=casetrack_backup_source', 'DB_PORT=3318', 'DB_PASSWORD='.$profile['application']['source_password']], ['DB_DATABASE=casetrack_backup_restore', 'DB_PORT=3319', 'DB_PASSWORD='.$profile['application']['target_password']], file_get_contents($restored['path'].'/config/synthetic.env'));
    drillWrite($restored['path'].'/config/restored.env', $restoredEnv);
    drillCall(['side' => 'restore', 'operation' => 'key-check']);
    drillCall(['side' => 'restore', 'operation' => 'reconcile-rollback']);
    $reconciler = [PHP_BINARY, '-d', 'extension=php_sodium.dll', $repo.'/deployment/reconcile-synthetic.php', DRILL_ROOT.'/evidence/profile.json'];
    drillAssert(rename(DRILL_ROOT.'/restore-db/synthetic-marker.json', $probeRoot.'/unmarked-target.json'), 'Unable to probe unmarked restore.');
    try {
        $probe = new Process($reconciler);
        $probe->run();
        drillAssert(! $probe->isSuccessful(), 'Unmarked target was accepted for reconciliation.');
    } finally {
        rename($probeRoot.'/unmarked-target.json', DRILL_ROOT.'/restore-db/synthetic-marker.json');
    }
    $badProfile = $profile;
    $badProfile['target'] = $profile['source'];
    drillWrite(DRILL_ROOT.'/evidence/refused-source-profile.json', json_encode($badProfile, JSON_THROW_ON_ERROR));
    $probe = new Process([PHP_BINARY, '-d', 'extension=php_sodium.dll', $repo.'/deployment/reconcile-synthetic.php', DRILL_ROOT.'/evidence/refused-source-profile.json']);
    $probe->run();
    drillAssert(! $probe->isSuccessful(), 'Source environment was accepted for reconciliation.');
    $beforeReconciliation = StatusStore::read($profile);
    drillAssert($beforeReconciliation['failure']['code'] === 'reconciliation_failed', 'Caught reconciliation refusal was not recorded.');
    drillProcess($reconciler);
    $afterReconciliation = StatusStore::read($profile);
    drillAssert($afterReconciliation === $beforeReconciliation, 'Successful reconciliation changed monitoring history or manufactured acceptance.');
    drillAssert(is_file(DRILL_ROOT.'/evidence/reconciliation-'.$id.'.json'), 'Reconciliation completion receipt is missing.');
    $sealed = file_get_contents(DRILL_ROOT.'/evidence/reconciliation-'.$id.'.box');
    $newPasswords = json_decode(sodium_crypto_secretbox_open(substr($sealed, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($sealed, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key), true, flags: JSON_THROW_ON_ERROR);
    drillAssert((int) $targetPdo->query('SELECT COUNT(*) FROM sessions')->fetchColumn() === 0, 'Restored sessions survived reconciliation.');
    drillAssert((int) $targetPdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() === 0 && is_file(DRILL_ROOT.'/evidence/reconciliation-'.$id.'-work.box') && is_dir(DRILL_ROOT.'/evidence/quarantined-imports-'.$id), 'Pending work was not quarantined.');
    foreach ($cookies as $name => $jar) {
        $response = drillCall(['side' => 'restore', 'operation' => 'http', 'uri' => '/home', 'cookies' => $jar]);
        drillAssert($response['status'] === 302 && str_contains($response['location'], '/login'), 'Restored obsolete session or remember token authenticated.');
    }
    foreach ([$initialPassword, $postPassword] as $obsoletePassword) {
        $response = drillCall(['side' => 'restore', 'operation' => 'http', 'method' => 'POST', 'uri' => '/login', 'data' => ['username' => 'drill-investigator-b', 'password' => $obsoletePassword]]);
        drillAssert($response['status'] === 302 && ! str_ends_with($response['location'], '/home'), 'Superseded credential authenticated.');
    }
    $freshCookies = [];
    foreach ($newPasswords as $username => $newPassword) {
        $response = drillCall(['side' => 'restore', 'operation' => 'http', 'method' => 'POST', 'uri' => '/login', 'data' => ['username' => $username, 'password' => $newPassword]]);
        if ($username === 'drill-departing') {
            drillAssert($response['status'] === 302 && ! str_ends_with($response['location'], '/home'), 'Reconciled deactivated account authenticated.');
        } else {
            drillAssert($response['status'] === 302 && str_ends_with($response['location'], '/home'), 'Restored current credentials could not authenticate.');
            $freshCookies[$username] = $response['cookies'];
        }
    }
    foreach ([['drill-investigator-a', '/cases/'.$case['id'], 200], ['drill-investigator-b', '/cases/'.$case['id'], 403], ['drill-supervisor-stable', '/cases/'.$case['id'], 200], ['drill-admin', '/cases/'.$case['id'], 403], ['drill-admin', '/admin/users', 200], ['drill-admin', '/admin/backup-status', 200], ['drill-supervisor-stable', '/admin/backup-status', 403], ['drill-supervisor', '/workload', 403]] as [$username, $uri, $expected]) {
        $response = drillCall(['side' => 'restore', 'operation' => 'http', 'uri' => $uri, 'cookies' => $freshCookies[$username]]);
        drillAssert($response['status'] === $expected, 'Restored authorization boundary failed.');
        if ($uri === '/admin/backup-status' && $expected === 200) {
            drillWrite(DRILL_ROOT.'/evidence/rendered-backup-status.html', $response['body']);
            drillAssert(str_contains($response['body'], 'Backup frequency not set') && ! str_contains($response['body'], DRILL_ROOT) && ! str_contains($response['body'], $case['docket_no']), 'Admin backup status leaked data or omitted frequency.');
        }
    }
    $beforeCase = drillCall(['side' => 'restore', 'operation' => 'case']);
    $casePayload['lock_version'] = $beforeCase['lock_version'];
    $editAuditSql = "SELECT COUNT(*) FROM audit_logs WHERE action_performed='EDIT' AND case_id=".(int) $case['id'].' AND user_id='.(int) $byName['drill-investigator-a']['id'];
    $auditsBeforeReconciliation = (int) $targetPdo->query($editAuditSql)->fetchColumn();
    $response = $request('/cases/'.$case['id'], $casePayload, $freshCookies['drill-investigator-a'], 'restore');
    drillAssert($response['status'] === 302, 'Authorized post-backup case reconciliation failed.');
    $afterCase = drillCall(['side' => 'restore', 'operation' => 'case']);
    drillAssert($afterCase['case_title'] === $postCase['case_title'] && $afterCase['lock_version'] === $beforeCase['lock_version'] + 1, 'Post-backup case change remains unresolved.');
    $audit = (int) $targetPdo->query($editAuditSql)->fetchColumn();
    drillAssert($audit === $auditsBeforeReconciliation + 1, 'Case reconciliation lacked its new transaction audit.');
    $recoverySeconds = microtime(true) - $recoveryStart;
    drillAssert(hash_equals($lastVerifiedHash, hash_file('sha256', $copy['artifact'])), 'Last verified generation changed.');
    $acceptedAt = gmdate('Y-m-d\TH:i:s\Z');
    $report = ['environment' => DRILL_ENV, 'accepted_at' => $acceptedAt, 'capture_seconds' => round($captureSeconds, 3), 'recovery_seconds' => round($recoverySeconds, 3), 'total_seconds' => round(microtime(true) - $started, 3), 'database_fidelity' => 'exact rows and inventory matched before reconciliation', 'original_app_key' => 'passed including wrong-key rejection', 'backup_encryption' => 'wrong-key, tamper, truncation and alternate-location recovery passed', 'restored_security' => 'current logins, role boundaries, deactivation, obsolete passwords/sessions/remember tokens checked', 'case_change' => 'reapplied using assigned investigator audited route', 'independent_recovery' => 'source server stopped before restore; no UI required', 'limits' => ['single host', 'single executing identity', 'no independent human custodian', 'synthetic HTTP kernel requests omit CSRF under testing', 'no office approval or recovery targets']];
    $previousDrill = StatusStore::read($profile)['drill'];
    foreach (['artifact-check', 'evidence-write'] as $failureProbe) {
        if ($failureProbe === 'artifact-check') {
            drillAssert(rename($captured['artifact'], $probeRoot.'/unavailable-artifact.ctbk'), 'Cannot prepare acceptance artifact failure.');
        } else {
            drillWrite(DRILL_ROOT.'/evidence/accepted.json', 'Synthetic evidence-write collision probe.');
        }
        try {
            $refused = false;
            try {
                drillPublishAcceptance($profile, $id, $report);
            } catch (Throwable) {
                $refused = true;
            }
            drillAssert($refused && StatusStore::read($profile)['drill'] === $previousDrill, 'Failed acceptance published an accepted drill.');
        } finally {
            if ($failureProbe === 'artifact-check') {
                rename($probeRoot.'/unavailable-artifact.ctbk', $captured['artifact']);
            } else {
                rename(DRILL_ROOT.'/evidence/accepted.json', $probeRoot.'/rejected-acceptance.json');
            }
        }
    }
    drillPublishAcceptance($profile, $id, $report);
    echo "Accepted synthetic backup and restore; protected evidence retained.\n";
} catch (Throwable $e) {
    file_put_contents(DRILL_ROOT.'/evidence/drill-error.txt', $e::class.': '.$e->getMessage()."\n".$e->getTraceAsString());
    file_put_contents(DRILL_ROOT.'/evidence/drill-error-'.bin2hex(random_bytes(6)).'.txt', $e::class.': '.$e->getMessage()."\n".$e->getTraceAsString());
    if (isset($profile) && class_exists(StatusStore::class) && is_file(DRILL_ROOT.'/status/state.json')) {
        try {
            StatusStore::publish($profile, StatusStore::result($profile, ['failure' => ['id' => bin2hex(random_bytes(16)), 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'code' => 'check_failed']]));
        } catch (Throwable) {
        }
    }
    fwrite(STDERR, "Synthetic drill failed; protected diagnostics retained.\n");
    exit(1);
} finally {
    foreach ($servers as $process) {
        $process->stop(5);
    }
}

<?php

namespace Tests\Unit;

use App\Support\Backup\BackupStatus;
use CaseTrack\Backup\Crypto;
use CaseTrack\Backup\Guard;
use CaseTrack\Backup\Profile;
use CaseTrack\Backup\RecoverySet;
use CaseTrack\Backup\StatusStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

require_once __DIR__.'/../../deployment/backup/Operator.php';

class BackupOperatorTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('sodium')) {
            $this->markTestSkipped('Run PHP with -d extension=php_sodium.dll.');
        }
        $base = PHP_OS_FAMILY === 'Windows' ? Profile::root().'/failure-probes' : sys_get_temp_dir();
        $this->directory = $base.'/unit-'.bin2hex(random_bytes(16));
        if (! is_dir(dirname($this->directory))) {
            mkdir(dirname($this->directory), 0700, true);
        }
        mkdir($this->directory, 0700);
    }

    private function payload(): array
    {
        return ['version' => 1, 'environment' => BackupStatus::ENVIRONMENT, 'producer' => 'casetrack-operator', 'sequence' => 1, 'result_id' => str_repeat('a', 32), 'checked_at' => '2026-01-01T01:00:00Z', 'capture' => ['id' => str_repeat('b', 32), 'completed_at' => '2026-01-01T00:00:00Z'], 'copy' => null, 'drill' => null, 'failure' => null];
    }

    public function test_signed_status_authenticates_exact_sanitized_fields_and_keeps_old_independent_events(): void
    {
        $keys = sodium_crypto_sign_keypair();
        $p = $this->payload();
        $p['copy'] = ['capture_id' => str_repeat('c', 32), 'verified_at' => '2025-12-30T00:00:00Z'];
        $p['drill'] = ['capture_id' => str_repeat('d', 32), 'accepted_at' => '2025-12-31T00:00:00Z'];
        $signed = BackupStatus::sign($p, sodium_crypto_sign_secretkey($keys));
        $this->assertSame($p, BackupStatus::verify($signed, sodium_crypto_sign_publickey($keys), BackupStatus::ENVIRONMENT));
        $tampered = json_decode($signed, true);
        $tampered['payload'] = base64_encode('{}');
        $this->expectException(RuntimeException::class);
        BackupStatus::verify(json_encode($tampered), sodium_crypto_sign_publickey($keys), BackupStatus::ENVIRONMENT);
    }

    public function test_status_refuses_extra_sensitive_fields_invalid_dates_and_future_claims(): void
    {
        $key = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
        foreach (['extra', 'bad_date', 'future', 'event_order', 'failure_code'] as $probe) {
            $p = $this->payload();
            match ($probe) {
                'extra' => $p['path'] = 'private',
                'bad_date' => $p['checked_at'] = '2026-02-30T00:00:00Z',
                'future' => $p['checked_at'] = '2099-01-01T00:00:00Z',
                'event_order' => $p['copy'] = ['capture_id' => str_repeat('b', 32), 'verified_at' => '2025-12-31T00:00:00Z'],
                'failure_code' => $p['failure'] = ['id' => str_repeat('e', 32), 'at' => '2026-01-01T00:00:00Z', 'code' => 'raw SQL error'],
            };
            try {
                BackupStatus::sign($p, $key);
                $this->fail('An invalid status was accepted: '.$probe);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_raw_signed_status_decoder_refuses_unknown_nested_and_envelope_fields(): void
    {
        $keys = sodium_crypto_sign_keypair();
        foreach (['payload', 'nested', 'envelope'] as $probe) {
            $p = $this->payload();
            if ($probe === 'payload') {
                $p['unknown'] = 'value';
            } elseif ($probe === 'nested') {
                $p['capture']['unknown'] = 'value';
            }
            $json = json_encode($p, JSON_THROW_ON_ERROR);
            $envelope = ['payload' => base64_encode($json), 'signature' => base64_encode(sodium_crypto_sign_detached($json, sodium_crypto_sign_secretkey($keys)))];
            if ($probe === 'envelope') {
                $envelope['unknown'] = 'value';
            }
            try {
                BackupStatus::verify(json_encode($envelope), sodium_crypto_sign_publickey($keys), BackupStatus::ENVIRONMENT);
                $this->fail('Unknown raw signed fields were accepted: '.$probe);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_application_profile_requires_dedicated_identity_and_nonempty_48_hex_credentials(): void
    {
        $validate = new \ReflectionMethod(Profile::class, 'application');
        $valid = ['user' => 'casetrack_app', 'source_password' => str_repeat('a', 48), 'target_password' => str_repeat('b', 48)];
        $validate->invoke(null, $valid);
        $this->addToAssertionCount(1);
        foreach ([['user' => 'root'], ['source_password' => ''], ['target_password' => str_repeat('b', 47)], ['source_password' => str_repeat('z', 48)], ['target_password' => 123], ['unknown' => 'field']] as $mutation) {
            try {
                $validate->invoke(null, array_replace($valid, $mutation));
                $this->fail('An unsafe application profile was accepted.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_release_file_inventory_allows_dependency_storage_but_refuses_application_storage_and_secrets(): void
    {
        $inventory = new \ReflectionMethod(RecoverySet::class, 'files');
        foreach (['vendor/symfony/http-foundation/Session/Storage/NativeSessionStorage.php', 'storage/private.txt', '.env', 'logs/app.log', 'bootstrap/cache/services.php'] as $index => $relative) {
            $fixture = $this->directory.'/inventory-'.$index;
            $p = ['root' => $this->directory, 'source_release' => $fixture.'/release', 'source_config' => $fixture.'/config', 'source_files' => $fixture.'/persistent'];
            foreach (['source_release', 'source_config', 'source_files'] as $key) {
                mkdir($p[$key], 0700, true);
            }
            $path = $p['source_release'].'/'.$relative;
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0700, true);
            }
            file_put_contents($path, 'synthetic fixture');
            try {
                $files = $inventory->invoke(null, $p);
                if ($index !== 0) {
                    $this->fail('An excluded application file was accepted: '.$relative);
                }
                $this->assertArrayHasKey('release/'.$relative, $files);
            } catch (RuntimeException) {
                $this->assertNotSame(0, $index, 'Dependency Session/Storage must remain deployable.');
            }
        }
    }

    public function test_replay_conflict_and_erased_failure_are_refused(): void
    {
        $old = $this->payload();
        $old['failure'] = ['id' => str_repeat('e', 32), 'at' => '2026-01-01T00:00:00Z', 'code' => 'copy_failed'];
        foreach (['sequence', 'identity', 'timestamp', 'erase_failure', 'alter_event'] as $probe) {
            $next = array_replace($old, ['sequence' => 2, 'result_id' => str_repeat('f', 32)]);
            match ($probe) {
                'sequence' => $next['sequence'] = 1,
                'identity' => $next['result_id'] = $old['result_id'],
                'timestamp' => $next['checked_at'] = '2026-01-01T00:59:59Z',
                'erase_failure' => $next['failure'] = null,
                'alter_event' => $next['capture']['completed_at'] = '2026-01-01T00:01:00Z',
            };
            try {
                StatusStore::transition($old, $next);
                $this->fail('A conflicting state was accepted: '.$probe);
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        StatusStore::transition($old, array_replace($old, ['sequence' => 2, 'result_id' => str_repeat('f', 32)]));
        $this->addToAssertionCount(1);
    }

    #[WithoutErrorHandler]
    public function test_streaming_encryption_requires_correct_key_final_tag_and_new_destination(): void
    {
        $key = random_bytes(32);
        $plain = $this->directory.'/plain';
        $encrypted = $this->directory.'/encrypted';
        file_put_contents($plain, random_bytes(2097200));
        Crypto::encrypt($plain, $encrypted, $key);
        Crypto::verify($encrypted, $key);
        Crypto::decrypt($encrypted, $this->directory.'/restored', $key);
        $this->assertSame(hash_file('sha256', $plain), hash_file('sha256', $this->directory.'/restored'));
        foreach (['wrong_key', 'truncated', 'tampered', 'appended'] as $probe) {
            $bytes = file_get_contents($encrypted);
            $probeKey = $key;
            match ($probe) {
                'wrong_key' => $probeKey = random_bytes(32),
                'truncated' => $bytes = substr($bytes, 0, -1),
                'tampered' => $bytes[100] = chr(ord($bytes[100]) ^ 1),
                'appended' => $bytes .= 'x',
            };
            $path = $this->directory.'/'.$probe;
            file_put_contents($path, $bytes);
            try {
                Crypto::verify($path, $probeKey);
                $this->fail('Invalid ciphertext was accepted: '.$probe);
            } catch (RuntimeException) {
                $this->assertFileExists($path);
            }
        }
        $this->expectException(RuntimeException::class);
        Guard::writeNew($encrypted, 'overwrite');
    }

    public function test_archive_and_profile_path_boundaries_fail_closed(): void
    {
        foreach (['../database.sql', 'release/../../outside', 'release/C:/secret', 'release/a\\b', 'release/CON.txt', 'release/file.', 'release/a//b', 'release/a/../b', 'release/a:stream'] as $entry) {
            try {
                RecoverySet::entry($entry);
                $this->fail('Unsafe archive member accepted.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        foreach (['release/vendor/autoload.php', 'config/application.env', 'persistent/file.txt', 'database.sql'] as $entry) {
            RecoverySet::entry($entry);
            $this->addToAssertionCount(1);
        }
        $this->expectException(RuntimeException::class);
        Guard::path($this->directory.'/../outside', $this->directory, false);
    }

    #[WithoutErrorHandler]
    public function test_failed_decryption_and_unavailable_destination_retain_partial_and_prior_good_generation(): void
    {
        $key = random_bytes(32);
        $plain = $this->directory.'/plain';
        $prior = $this->directory.'/prior-good.ctbk';
        file_put_contents($plain, random_bytes(2097200));
        Crypto::encrypt($plain, $prior, $key);
        $hash = hash_file('sha256', $prior);
        $broken = $this->directory.'/truncated.ctbk';
        file_put_contents($broken, substr(file_get_contents($prior), 0, -1));
        $partial = $this->directory.'/partial';
        try {
            Crypto::decrypt($broken, $partial, $key);
            $this->fail('Truncated decryption was accepted.');
        } catch (RuntimeException) {
            $this->assertFileExists($partial);
            $this->assertGreaterThan(0, filesize($partial));
        }
        try {
            Crypto::encrypt($plain, $this->directory.'/unavailable/path.ctbk', $key);
            $this->fail('Unavailable destination was accepted.');
        } catch (RuntimeException) {
            $this->assertSame($hash, hash_file('sha256', $prior));
            Crypto::verify($prior, $key);
        }
    }

    public function test_native_capture_failure_and_lost_lock_heartbeat_keep_partial_evidence(): void
    {
        $native = new \ReflectionMethod(RecoverySet::class, 'native');
        $partial = $this->directory.'/partial.sql';
        $stderr = $this->directory.'/native.stderr';
        $script = 'file_put_contents('.var_export($partial, true).',"partial synthetic SQL");fwrite(STDERR,"synthetic failure");exit(7);';
        try {
            $native->invoke(null, [PHP_BINARY, '-r', $script], $stderr, static fn () => null);
            $this->fail('Nonzero native capture was accepted.');
        } catch (RuntimeException) {
            $this->assertFileExists($partial);
            $this->assertFileExists($stderr);
        }
        $called = 0;
        try {
            $native->invoke(null, [PHP_BINARY, '-r', 'usleep(5000000);'], $this->directory.'/heartbeat.stderr', static function () use (&$called): void {
                $called++;
                throw new RuntimeException('capture_failed');
            });
            $this->fail('A lost lock heartbeat was accepted.');
        } catch (RuntimeException) {
            $this->assertSame(1, $called);
            $this->assertFileExists($this->directory.'/heartbeat.stderr');
        }
    }

    public function test_capture_heartbeat_throttles_file_checks_but_forces_boundaries_and_propagates_lock_loss(): void
    {
        $factory = new \ReflectionMethod(RecoverySet::class, 'heartbeat');
        $calls = 0;
        $lost = false;
        $heartbeat = $factory->invoke(null, static function () use (&$calls, &$lost): void {
            $calls++;
            if ($lost) {
                throw new RuntimeException('capture_failed');
            }
        });
        $heartbeat(true);
        for ($i = 0; $i < 10; $i++) {
            $heartbeat();
        }
        $this->assertSame(1, $calls);
        $heartbeat(true);
        $this->assertSame(2, $calls);
        $lost = true;
        $this->expectException(RuntimeException::class);
        $heartbeat(true);
    }

    public function test_extraction_rejects_traversal_before_creating_any_archive_member(): void
    {
        $zip = new ZipArchive;
        $path = $this->directory.'/malicious.zip';
        $zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL);
        $files = ['database.sql' => ['size' => 0, 'sha256' => hash('sha256', '')], 'baseline.json' => ['size' => 2, 'sha256' => hash('sha256', '{}')], '../escape' => ['size' => 1, 'sha256' => hash('sha256', 'x')]];
        $zip->addFromString('manifest.json', json_encode(['version' => 1, 'environment' => BackupStatus::ENVIRONMENT, 'capture_id' => str_repeat('a', 32), 'captured_at' => '2026-01-01T00:00:00Z', 'files' => $files]));
        $zip->addFromString('database.sql', '');
        $zip->addFromString('baseline.json', '{}');
        $zip->addFromString('../escape', 'x');
        $zip->close();
        $output = $this->directory.'/out';
        mkdir($output);
        try {
            RecoverySet::extract($path, $output, $this->directory, str_repeat('a', 32));
            $this->fail('Traversal archive was accepted.');
        } catch (RuntimeException) {
            $this->assertSame(['.', '..'], scandir($output));
        }
    }

    public function test_restore_sql_validator_preserves_dump_data_and_supported_modes(): void
    {
        $validate = new \ReflectionMethod(RecoverySet::class, 'validateSql');
        $fixtures = [
            <<<'SQL'
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
CREATE TABLE `cases` (`title` text, `description` text);
INSERT INTO `cases` VALUES ('CREATE DATABASE and DROP DATABASE', 'USE other; `casetrack_backup_source`.cases'),
('escaped \' quote, \\ slash, \" quote', 'multiline
USE other
DROP DATABASE other
CREATE DATABASE other');
/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
SQL,
            <<<'SQL'
SET SQL_MODE='NO_BACKSLASH_ESCAPES';
INSERT INTO `cases` VALUES ('doubled '' quote with trailing slash \', 'CREATE DATABASE other');
SET SQL_MODE='ANSI_QUOTES,NO_BACKSLASH_ESCAPES';
INSERT INTO "cases" VALUES ('DROP DATABASE other', 'USE other; `casetrack_backup_source`.cases');
SET SQL_MODE='';
INSERT INTO `cases` VALUES ("CREATE DATABASE other", 'doubled '' quote');
SQL,
            <<<'SQL'
-- CREATE DATABASE other
# USE casetrack_backup_source
/* DROP DATABASE other; `casetrack_backup_source`.cases */
INSERT INTO `cases` VALUES ('/*! CREATE DATABASE other */', '/*M! USE other */', '-- DROP DATABASE other');
SQL,
        ];
        foreach ($fixtures as $sql) {
            $path = $this->directory.'/database.sql';
            file_put_contents($path, $sql);
            $validate->invoke(null, $path);
            $this->assertSame($sql, file_get_contents($path), 'Validation must not rewrite data.');
        }
    }

    public function test_restore_sql_validator_rejects_executable_selection_and_malformed_input(): void
    {
        $validate = new \ReflectionMethod(RecoverySet::class, 'validateSql');
        foreach ([
            'CREATE DATABASE other;',
            'DROP /* ordinary comment */ DATABASE other;',
            'SELECT 1; USE other;',
            'INSERT INTO `casetrack_backup_source` . `cases` VALUES (1);',
            'SELECT * FROM casetrack_backup_source.cases;',
            '/*!40101 CREATE DATABASE other */;',
            '/*M!100100 USE other */;',
            'CREATE /*!40101 DATABASE */ other;',
            'CREATE OR REPLACE DATABASE other;',
            "/*!999999 SET SQL_MODE='NO_BACKSLASH_ESCAPES' */; SELECT 1;",
            "/*!50700 SET SQL_MODE='NO_BACKSLASH_ESCAPES' */; SELECT 1;",
            "/*M!100500 SET SQL_MODE='NO_BACKSLASH_ESCAPES' */; SELECT 1;",
            '/*! -- comment */ DROP DATABASE other;',
            "SET SQL_MODE=''; SET @SQL_MODE='NO_BACKSLASH_ESCAPES'; SELECT 'slash\\\\'; DROP DATABASE other;",
            "SET SQL_MODE=''; SET `SQL_MODE`='NO_BACKSLASH_ESCAPES'; SELECT 'slash\\'; USE other;",
            "SET GLOBAL SQL_MODE='NO_BACKSLASH_ESCAPES';",
            "SET STATEMENT SQL_MODE='NO_BACKSLASH_ESCAPES' FOR SELECT 1;",
            'SET SQL_MODE="ANSI_QUOTES"; SELECT * FROM "casetrack_backup_source"."cases";',
            "SET SQL_MODE='NO_BACKSLASH_ESCAPES'; SELECT 'slash\\'; USE other;",
            "SELECT 'unterminated",
            '/* unterminated',
            '/*!40101 SELECT 1',
            "SET SQL_MODE=CONCAT(@@SQL_MODE, ',ANSI_QUOTES');",
        ] as $sql) {
            $path = $this->directory.'/database.sql';
            file_put_contents($path, $sql);
            try {
                $validate->invoke(null, $path);
                $this->fail('Unsafe SQL was accepted: '.$sql);
            } catch (RuntimeException $exception) {
                $this->assertSame('restore_failed', $exception->getMessage());
                $this->assertSame($sql, file_get_contents($path));
            }
        }
        $missing = $this->directory.'/missing.sql';
        set_error_handler(static fn (int $severity, string $message): bool => $severity === E_WARNING && str_contains($message, $missing));
        try {
            $this->expectException(RuntimeException::class);
            $validate->invoke(null, $missing);
        } finally {
            restore_error_handler();
        }
    }

    #[DataProvider('savedModeMutations')]
    public function test_restore_sql_validator_refuses_stale_saved_modes(string $mutation): void
    {
        $sql = "SET SQL_MODE=''; SET @OLD_SQL_MODE=@@SQL_MODE; ".$mutation.<<<'SQL'
 SET SQL_MODE=@OLD_SQL_MODE; SELECT 'slash\'; DROP DATABASE other; -- ' ;
SQL;
        $path = $this->directory.'/database.sql';
        file_put_contents($path, $sql);
        $this->expectException(RuntimeException::class);
        (new \ReflectionMethod(RecoverySet::class, 'validateSql'))->invoke(null, $path);
    }

    public static function savedModeMutations(): array
    {
        return [
            'SET equals' => ["SET @OLD_SQL_MODE='NO_BACKSLASH_ESCAPES';"],
            'SET colon equals' => ["SET @OLD_SQL_MODE:='NO_BACKSLASH_ESCAPES';"],
            'same SET equals' => ["SET @OLD_SQL_MODE=@@SQL_MODE, @OLD_SQL_MODE='NO_BACKSLASH_ESCAPES';"],
            'same SET colon equals' => ["SET @OLD_SQL_MODE=@@SQL_MODE, @OLD_SQL_MODE:='NO_BACKSLASH_ESCAPES';"],
            'SELECT assignment' => ["SELECT @OLD_SQL_MODE:='NO_BACKSLASH_ESCAPES';"],
            'SELECT INTO' => ["SELECT 'NO_BACKSLASH_ESCAPES' INTO @OLD_SQL_MODE;"],
            'quoted variable' => ["SET @'old_sql_mode'='NO_BACKSLASH_ESCAPES';"],
            'identifier variable' => ["SET @`old_sql_mode`='NO_BACKSLASH_ESCAPES';"],
            'expression assignment' => ["SET @OLD_SQL_MODE=CONCAT('NO_BACKSLASH_ESCAPES');"],
        ];
    }

    #[DataProvider('artifactKinds')]
    public function test_check_artifacts_rejects_valid_generation_substitution_for_capture_and_copy(string $kind): void
    {
        [$p, $old] = $this->checkFixture($kind);
        $path = $this->artifactPath($p, $old, $kind);
        $older = $p['root'].'/older.ctbk';
        file_put_contents($p['root'].'/plain-'.$kind, 'older independent generation');
        Crypto::encrypt($p['root'].'/plain-'.$kind, $older, file_get_contents($p['keys']['recovery']));
        Crypto::verify($older, file_get_contents($p['keys']['recovery']));
        Crypto::verify($path, file_get_contents($p['keys']['recovery']));
        $this->assertNotSame(hash_file('sha256', $older), hash_file('sha256', $path));
        copy($older, $path);
        $this->assertRejectedArtifactCheck($p, $old);
        Crypto::verify($older, file_get_contents($p['keys']['recovery']));
    }

    #[DataProvider('artifactKinds')]
    public function test_check_artifacts_validates_each_receipt_and_authenticated_ciphertext(string $kind): void
    {
        foreach (['missing_receipt', 'malformed_json', 'missing_field', 'bad_type', 'wrong_id', 'wrong_hash', 'malformed_hash', 'missing_artifact', 'unreadable_artifact', 'invalid_ciphertext'] as $probe) {
            [$p, $old] = $this->checkFixture($kind);
            $artifact = $this->artifactPath($p, $old, $kind);
            $receipt = dirname($artifact).($kind === 'capture' ? '/capture.json' : '/verified.json');
            $identity = $kind === 'capture' ? 'id' : 'capture_id';
            $hash = $kind === 'capture' ? 'artifact_sha256' : 'sha256';
            $data = json_decode(file_get_contents($receipt), true);
            switch ($probe) {
                case 'missing_receipt':
                    unlink($receipt);
                    break;
                case 'malformed_json':
                    file_put_contents($receipt, '{');
                    break;
                case 'missing_field':
                    unset($data[$hash]);
                    break;
                case 'bad_type':
                    $data[$hash] = [];
                    break;
                case 'wrong_id':
                    $data[$identity] = str_repeat('f', 32);
                    break;
                case 'wrong_hash':
                    $data[$hash] = str_repeat('0', 64);
                    break;
                case 'malformed_hash':
                    $data[$hash] = 'invalid';
                    break;
                case 'missing_artifact':
                    unlink($artifact);
                    break;
                case 'unreadable_artifact':
                    unlink($artifact);
                    mkdir($artifact);
                    break;
                case 'invalid_ciphertext':
                    file_put_contents($artifact, 'invalid ciphertext');
                    $data[$hash] = hash_file('sha256', $artifact);
                    break;
            }
            if (! in_array($probe, ['missing_receipt', 'malformed_json'], true)) {
                file_put_contents($receipt, json_encode($data, JSON_THROW_ON_ERROR));
            }
            $this->assertRejectedArtifactCheck($p, $old);
        }
    }

    public function test_check_artifacts_accepts_matching_independent_generations_and_null_events(): void
    {
        [$p, $old] = $this->checkFixture('capture');
        $old['copy'] = ['capture_id' => str_repeat('c', 32), 'verified_at' => '2026-01-01T00:00:00Z'];
        $this->writeCheckArtifact($p, $old, 'copy');
        $check = new \ReflectionMethod(RecoverySet::class, 'checkArtifacts');
        $check->invoke(null, $p, $old);
        $this->assertNotSame($old['capture']['id'], $old['copy']['capture_id']);
        $check->invoke(null, [], ['capture' => null, 'copy' => null]);
        $this->assertSame('synthetic prior status', file_get_contents($p['root'].'/status.json'));
    }

    public static function artifactKinds(): array
    {
        return [['capture'], ['copy']];
    }

    private function checkFixture(string $kind): array
    {
        $root = $this->directory.'/check-'.bin2hex(random_bytes(8));
        mkdir($root);
        $p = ['root' => $root, 'keys' => ['recovery' => $root.'/recovery.key']];
        file_put_contents($p['keys']['recovery'], random_bytes(32));
        file_put_contents($root.'/status.json', 'synthetic prior status');
        $old = ['capture' => null, 'copy' => null];
        $old[$kind] = $kind === 'capture'
            ? ['id' => str_repeat('b', 32), 'completed_at' => '2026-01-01T00:00:00Z']
            : ['capture_id' => str_repeat('c', 32), 'verified_at' => '2026-01-01T00:00:00Z'];
        $this->writeCheckArtifact($p, $old, $kind);

        return [$p, $old];
    }

    private function artifactPath(array $p, array $old, string $kind): string
    {
        return $p['root'].($kind === 'capture' ? '/staging/'.$old[$kind]['id'] : '/separate-copy/'.$old[$kind]['capture_id']).'/recovery.ctbk';
    }

    private function writeCheckArtifact(array $p, array $old, string $kind): void
    {
        $artifact = $this->artifactPath($p, $old, $kind);
        mkdir(dirname($artifact), 0700, true);
        $plain = $p['root'].'/plain-'.$kind;
        file_put_contents($plain, 'independent generation '.$kind);
        Crypto::encrypt($plain, $artifact, file_get_contents($p['keys']['recovery']));
        $receipt = $old[$kind] + [($kind === 'capture' ? 'artifact_sha256' : 'sha256') => hash_file('sha256', $artifact)];
        file_put_contents(dirname($artifact).($kind === 'capture' ? '/capture.json' : '/verified.json'), json_encode($receipt, JSON_THROW_ON_ERROR));
    }

    private function assertRejectedArtifactCheck(array $p, array $old): void
    {
        $before = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p['root'], \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile()) {
                $before[$file->getPathname()] = hash_file('sha256', $file->getPathname());
            }
        }
        try {
            (new \ReflectionMethod(RecoverySet::class, 'checkArtifacts'))->invoke(null, $p, $old);
        } catch (RuntimeException|\JsonException) {
            foreach ($before as $path => $hash) {
                $this->assertSame($hash, hash_file('sha256', $path), 'Failed checks must preserve protected evidence.');
            }

            return;
        }
        $this->fail('An invalid artifact/receipt was accepted.');
    }
}

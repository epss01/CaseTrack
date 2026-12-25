<?php

namespace CaseTrack\Backup;

use App\Support\Backup\BackupStatus;
use PDO;
use RuntimeException;
use ZipArchive;

require_once __DIR__.'/../../app/Support/Backup/BackupStatus.php';

final class Guard
{
    public static function fail(string $code = 'check_failed'): never
    {
        throw new RuntimeException($code);
    }

    public static function keys(mixed $a, array $keys): void
    {
        if (! is_array($a) || count($a) !== count($keys) || array_diff($keys, array_keys($a))) {
            self::fail();
        }
    }

    public static function normalized(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    /** Reject links in every existing ancestor, including Windows junctions. */
    public static function path(string $path, string $root, bool $exists = true): string
    {
        $path = self::normalized($path);
        $root = rtrim(self::normalized($root), '/');
        if (($path !== $root && ! str_starts_with($path, $root.'/')) || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)|[\x00-\x1f]~', $path) || str_contains($path, ':') && ! preg_match('~\A[A-Za-z]:/[^:]+\z~D', $path)) {
            self::fail();
        }
        $current = $path;
        while (true) {
            if (is_link($current)) {
                self::fail();
            }
            if (file_exists($current)) {
                $real = realpath($current);
                if ($real === false || strcasecmp(self::normalized($real), rtrim($current, '/')) !== 0) {
                    self::fail();
                }
            }
            $parent = self::normalized(dirname($current));
            if ($parent === $current || $current === $root) {
                break;
            }
            $current = $parent;
        }
        if ($exists && ! file_exists($path)) {
            self::fail();
        }

        return $path;
    }

    public static function writeNew(string $path, string $bytes): void
    {
        $handle = @fopen($path, 'xb');
        if ($handle === false) {
            self::fail();
        }
        try {
            if (fwrite($handle, $bytes) !== strlen($bytes) || ! fflush($handle)) {
                self::fail();
            }
        } finally {
            fclose($handle);
        }
    }

    public static function json(string $path): array
    {
        $bytes = @file_get_contents($path);
        if ($bytes === false) {
            self::fail();
        }
        $result = json_decode($bytes, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($result)) {
            self::fail();
        }

        return $result;
    }

    public static function process(array $argv): array
    {
        $pipes = [];
        $process = proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            self::fail();
        }
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return ['code' => proc_close($process), 'output' => $output, 'error' => $error];
    }

    public static function id(string $id): string
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/D', $id)) {
            self::fail();
        }

        return $id;
    }
}

final class Crypto
{
    private const MAGIC = "CTBK1\0";

    private const CHUNK = 1048576;

    public static function encrypt(string $input, string $output, string $key): void
    {
        self::key($key);
        $source = @fopen($input, 'rb');
        $target = @fopen($output, 'xb');
        if ($source === false || $target === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            Guard::fail('encryption_failed');
        }
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            self::write($target, self::MAGIC.$header);
            while (! feof($source)) {
                $chunk = fread($source, self::CHUNK);
                if ($chunk === false) {
                    Guard::fail('encryption_failed');
                }
                $encrypted = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
                self::write($target, pack('N', strlen($encrypted)).$encrypted);
            }
            $final = sodium_crypto_secretstream_xchacha20poly1305_push($state, '', '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            self::write($target, pack('N', strlen($final)).$final);
            if (! fflush($target)) {
                Guard::fail('encryption_failed');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    public static function decrypt(string $input, string $output, string $key): void
    {
        self::read($input, $output, $key);
    }

    public static function verify(string $input, string $key): void
    {
        self::read($input, null, $key);
    }

    private static function read(string $input, ?string $output, string $key): void
    {
        self::key($key);
        $source = @fopen($input, 'rb');
        $target = $output === null ? null : @fopen($output, 'xb');
        if ($source === false || $target === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            Guard::fail('encryption_failed');
        }
        try {
            if (self::exact($source, strlen(self::MAGIC)) !== self::MAGIC) {
                Guard::fail('encryption_failed');
            }
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull(self::exact($source, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
            while (true) {
                $length = unpack('Nlength', self::exact($source, 4))['length'];
                if ($length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES || $length > self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    Guard::fail('encryption_failed');
                }
                $decoded = sodium_crypto_secretstream_xchacha20poly1305_pull($state, self::exact($source, $length));
                if ($decoded === false) {
                    Guard::fail('encryption_failed');
                }
                [$plain, $tag] = $decoded;
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    if ($plain !== '' || fread($source, 1) !== '') {
                        Guard::fail('encryption_failed');
                    }
                    break;
                }
                if ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE) {
                    Guard::fail('encryption_failed');
                }
                if (is_resource($target)) {
                    self::write($target, $plain);
                }
            }
            if (is_resource($target) && ! fflush($target)) {
                Guard::fail('encryption_failed');
            }
        } finally {
            fclose($source);
            if (is_resource($target)) {
                fclose($target);
            }
        }
    }

    private static function exact($stream, int $length): string
    {
        $bytes = '';
        while (strlen($bytes) < $length) {
            $chunk = fread($stream, $length - strlen($bytes));
            if ($chunk === false || $chunk === '') {
                Guard::fail('encryption_failed');
            }
            $bytes .= $chunk;
        }

        return $bytes;
    }

    private static function write($stream, string $bytes): void
    {
        while ($bytes !== '') {
            $written = fwrite($stream, $bytes);
            if ($written === false || $written === 0) {
                Guard::fail('encryption_failed');
            }
            $bytes = substr($bytes, $written);
        }
    }

    private static function key(string $key): void
    {
        if (! extension_loaded('sodium') || strlen($key) !== 32) {
            Guard::fail('encryption_failed');
        }
    }
}

final class RecoverySet
{
    public static function capture(array $p): array
    {
        StatusStore::read($p);
        $id = bin2hex(random_bytes(16));
        $directory = Guard::path($p['root'].'/staging/'.$id, $p['root'], false);
        if (! mkdir($directory)) {
            Guard::fail('capture_failed');
        }
        $pdo = Profile::connect($p, 'source');
        $pdo->exec('FLUSH TABLES WITH READ LOCK');
        $connection = (string) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
        $heartbeat = self::heartbeat(static function () use ($pdo, $connection): void {
            if ((string) $pdo->query('SELECT CONNECTION_ID()')->fetchColumn() !== $connection) {
                Guard::fail('capture_failed');
            }
        });
        try {
            $heartbeat(true);
            $before = self::inventory($pdo);
            $heartbeat(true);
            $files = self::files($p);
            $heartbeat(true);
            $options = Profile::clientOptions($p, 'source');
            self::native([$p['tools']['dump'], '--defaults-file='.$options, '--single-transaction', '--quick', '--routines', '--events', '--triggers', '--hex-blob', '--skip-lock-tables', '--default-character-set=utf8mb4', '--result-file='.$directory.'/database.sql', $p['source']['database']], $directory.'/dump.stderr', $heartbeat);
            $heartbeat(true);
            if (! is_file($directory.'/database.sql') || filesize($directory.'/database.sql') < 1) {
                Guard::fail('capture_failed');
            }
            Guard::writeNew($directory.'/baseline.json', json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            $files['database.sql'] = self::file($directory.'/database.sql');
            $files['baseline.json'] = self::file($directory.'/baseline.json');
            $zip = new ZipArchive;
            if ($zip->open($directory.'/recovery.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                Guard::fail('capture_failed');
            }
            $manifestFiles = [];
            foreach ($files as $relative => $file) {
                $heartbeat();
                if (! $zip->addFile($file['path'], $relative)) {
                    Guard::fail('capture_failed');
                }
                $manifestFiles[$relative] = ['size' => $file['size'], 'sha256' => $file['sha256']];
            }
            $manifest = ['version' => 1, 'environment' => $p['environment'], 'capture_id' => $id, 'captured_at' => gmdate('Y-m-d\TH:i:s\Z'), 'files' => $manifestFiles];
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
            if (! $zip->close()) {
                Guard::fail('capture_failed');
            }
            $heartbeat(true);
            $afterFiles = self::files($p);
            unset($files['database.sql'], $files['baseline.json']);
            if ($before !== self::inventory($pdo) || $files !== $afterFiles) {
                Guard::fail('capture_failed');
            }
            $heartbeat(true);
        } finally {
            $pdo->exec('UNLOCK TABLES');
        }
        $key = StatusStore::key($p, 'primary');
        Crypto::encrypt($directory.'/recovery.zip', $directory.'/recovery.ctbk', $key);
        Crypto::verify($directory.'/recovery.ctbk', $key);
        $complete = ['id' => $id, 'completed_at' => gmdate('Y-m-d\TH:i:s\Z')];
        Guard::writeNew($directory.'/capture.json', json_encode($complete + ['artifact_sha256' => hash_file('sha256', $directory.'/recovery.ctbk')], JSON_THROW_ON_ERROR));
        StatusStore::publish($p, StatusStore::result($p, ['capture' => $complete]));

        return ['id' => $id, 'artifact' => $directory.'/recovery.ctbk', 'baseline' => $before, 'manifest' => $manifest];
    }

    private static function heartbeat(callable $check): \Closure
    {
        $last = 0;

        return static function (bool $force = false) use ($check, &$last): void {
            $now = hrtime(true);
            if ($force || $now - $last >= 250000000) {
                $check();
                $last = $now;
            }
        };
    }

    public static function copy(array $p, string $id): array
    {
        StatusStore::read($p);
        Guard::id($id);
        $source = Guard::path($p['root'].'/staging/'.$id.'/recovery.ctbk', $p['root']);
        $complete = Guard::json(Guard::path($p['root'].'/staging/'.$id.'/capture.json', $p['root']));
        if ($complete['id'] !== $id || ! hash_equals($complete['artifact_sha256'], hash_file('sha256', $source))) {
            Guard::fail('copy_failed');
        }
        $directory = Guard::path($p['root'].'/separate-copy/'.$id, $p['root'], false);
        if (! mkdir($directory)) {
            Guard::fail('copy_failed');
        }
        $destination = $directory.'/recovery.ctbk';
        self::copyNew($source, $destination);
        if (! hash_equals(hash_file('sha256', $source), hash_file('sha256', $destination))) {
            Guard::fail('copy_failed');
        }
        Crypto::verify($destination, StatusStore::key($p, 'recovery'));
        $result = ['capture_id' => $id, 'verified_at' => gmdate('Y-m-d\TH:i:s\Z')];
        Guard::writeNew($directory.'/verified.json', json_encode($result + ['sha256' => hash_file('sha256', $destination)], JSON_THROW_ON_ERROR));
        StatusStore::publish($p, StatusStore::result($p, ['copy' => $result]));

        return ['id' => $id, 'artifact' => $destination];
    }

    public static function restore(array $p, string $id): array
    {
        StatusStore::read($p);
        Guard::id($id);
        $pdo = Profile::connect($p, 'target');
        self::emptyTarget($pdo);
        $artifact = Guard::path($p['root'].'/separate-copy/'.$id.'/recovery.ctbk', $p['root']);
        $verified = Guard::json(Guard::path($p['root'].'/separate-copy/'.$id.'/verified.json', $p['root']));
        if ($verified['capture_id'] !== $id || ! hash_equals($verified['sha256'], hash_file('sha256', $artifact))) {
            Guard::fail('restore_failed');
        }
        $directory = Guard::path($p['root'].'/restore-app/'.$id, $p['root'], false);
        if (! mkdir($directory)) {
            Guard::fail('restore_failed');
        }
        Crypto::decrypt($artifact, $directory.'/recovery.zip', StatusStore::key($p, 'recovery'));
        $manifest = self::extract($directory.'/recovery.zip', $directory, $p['root'], $id);
        $baseline = Guard::json($directory.'/baseline.json');
        self::emptyTarget($pdo);
        self::validateSql($directory.'/database.sql');
        $options = Profile::clientOptions($p, 'target');
        self::native([$p['tools']['client'], '--defaults-file='.$options, '--default-character-set=utf8mb4', '--abort-source-on-error', '--skip-reconnect', '--database='.$p['target']['database'], '--execute=source '.$directory.'/database.sql'], $directory.'/restore.stderr', static fn () => Profile::connect($p, 'target'));
        $actual = self::inventory($pdo);
        if ($actual !== $baseline) {
            Guard::fail('restore_failed');
        }
        $marker = ['capture_id' => $id, 'manifest_sha256' => hash_file('sha256', $directory.'/manifest.json')];
        Guard::writeNew($p['root'].'/restore-db/restored-capture.json', json_encode($marker, JSON_THROW_ON_ERROR));

        return ['id' => $id, 'path' => $directory, 'baseline' => $baseline, 'manifest' => $manifest];
    }

    public static function check(array $p): array
    {
        Profile::validate($p);
        $old = StatusStore::read($p);
        self::checkArtifacts($p, $old);

        return StatusStore::publish($p, StatusStore::result($p));
    }

    private static function validateSql(string $path): void
    {
        $sql = @file_get_contents($path);
        if ($sql === false || $sql === '') {
            Guard::fail('restore_failed');
        }
        $tokens = [];
        // Native dumps reset SQL_MODE before data; refuse ambiguous quoting until then.
        $mode = null;
        $savedModes = [];
        $commentEnd = null;
        $conditionalMode = false;
        $length = strlen($sql);
        for ($i = 0; $i < $length;) {
            if ($i === $commentEnd) {
                $i += 2;
                $commentEnd = null;

                continue;
            }
            $char = $sql[$i];
            if (ctype_space($char)) {
                $i++;

                continue;
            }
            if ($char === '#' || substr($sql, $i, 2) === '--' && ($i + 2 === $length || ord($sql[$i + 2]) <= 32)) {
                $i = min(strpos($sql, "\n", $i) ?: $length, $commentEnd ?? $length);

                continue;
            }
            if (substr($sql, $i, 2) === '/*') {
                if ($commentEnd !== null || ($end = strpos($sql, '*/', $i + 2)) === false) {
                    Guard::fail('restore_failed');
                }
                if (preg_match('/\G\/\*(!|M!)([0-9]*)\s*/A', $sql, $match, 0, $i)) {
                    // Inspect executable comments even when their version gate would skip them.
                    $commentEnd = $end;
                    $version = (int) $match[2];
                    $conditionalMode = $conditionalMode || $version > 100400 || $match[1] === '!' && $version >= 50700 && $version <= 99999;
                    $i += strlen($match[0]);
                } else {
                    $i = $end + 2;
                }

                continue;
            }
            if ($char === "'" || $char === '"' || $char === '`') {
                if ($char === '"' && $mode === null) {
                    Guard::fail('restore_failed');
                }
                $identifier = $char === '`' || $char === '"' && $mode['ansi'];
                $value = '';
                $closed = false;
                for ($i++; $i < ($commentEnd ?? $length); $i++) {
                    if ($sql[$i] === $char) {
                        if ($i + 1 < ($commentEnd ?? $length) && $sql[$i + 1] === $char) {
                            $value .= $char;
                            $i++;

                            continue;
                        }
                        $i++;
                        $closed = true;
                        break;
                    }
                    if (! $identifier && $sql[$i] === '\\') {
                        if ($mode === null) {
                            Guard::fail('restore_failed');
                        }
                        if ($mode['escapes']) {
                            if (++$i >= ($commentEnd ?? $length)) {
                                Guard::fail('restore_failed');
                            }
                        }
                    }
                    $value .= $sql[$i];
                }
                if (! $closed) {
                    Guard::fail('restore_failed');
                }
                $tokens[] = [$identifier ? 'identifier' : 'string', $value];

                continue;
            }
            if ($char === ';') {
                self::validateSqlStatement($tokens, $mode, $savedModes, $conditionalMode);
                $tokens = [];
                $conditionalMode = false;
                $i++;

                continue;
            }
            if (preg_match('/\G[A-Za-z0-9_$]+/A', $sql, $match, 0, $i)) {
                $tokens[] = ['word', strtoupper($match[0])];
                $i += strlen($match[0]);
            } else {
                $tokens[] = ['symbol', $char];
                $i++;
            }
        }
        self::validateSqlStatement($tokens, $mode, $savedModes, $conditionalMode);
    }

    private static function validateSqlStatement(array $tokens, ?array &$mode, array &$savedModes, bool $conditionalMode): void
    {
        foreach ($tokens as $i => [$kind, $value]) {
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            if ($kind === 'word' && ($value === 'USE' || $value === 'DATABASE' && in_array($previous, [['word', 'CREATE'], ['word', 'DROP'], ['word', 'REPLACE']], true))
                || in_array($kind, ['word', 'identifier'], true) && strcasecmp($value, 'casetrack_backup_source') === 0 && $next === ['symbol', '.']) {
                Guard::fail('restore_failed');
            }
            if ($previous === ['symbol', '@'] && ($tokens[$i - 2] ?? null) !== ['symbol', '@']) {
                // Only exact dump snapshots remain trusted after a user-variable reference.
                unset($savedModes[strtoupper($value)]);
                if (! $conditionalMode && ($tokens[0] ?? null) === ['word', 'SET'] && $kind === 'word'
                    && array_slice($tokens, $i + 1, 4) === [['symbol', '='], ['symbol', '@'], ['symbol', '@'], ['word', 'SQL_MODE']]
                    && (! isset($tokens[$i + 5]) || $tokens[$i + 5] === ['symbol', ','])) {
                    $savedModes[$value] = $mode;
                }
            }
            if (($tokens[0] ?? null) !== ['word', 'SET']) {
                continue;
            }
            if (! in_array($kind, ['word', 'identifier'], true) || strcasecmp($value, 'SQL_MODE') !== 0 || $next !== ['symbol', '=']) {
                continue;
            }
            if ($previous === ['symbol', '@'] && ($tokens[$i - 2] ?? null) !== ['symbol', '@']) {
                continue;
            }
            if ($conditionalMode || in_array(['word', 'GLOBAL'], array_slice($tokens, 1, $i - 1), true) || ($tokens[1] ?? null) === ['word', 'STATEMENT']) {
                Guard::fail('restore_failed');
            }
            $assigned = $tokens[$i + 2] ?? null;
            if (($assigned[0] ?? null) === 'string' && preg_match('/\A[A-Za-z0-9_, ]*\z/D', $assigned[1])) {
                $names = array_map('trim', explode(',', strtoupper($assigned[1])));
                $mode = [
                    'ansi' => (bool) array_intersect($names, ['ANSI_QUOTES', 'ANSI', 'DB2', 'MAXDB', 'MSSQL', 'ORACLE', 'POSTGRESQL']),
                    'escapes' => ! in_array('NO_BACKSLASH_ESCAPES', $names, true),
                ];
                $end = $i + 3;
            } elseif ($assigned === ['symbol', '@'] && ($tokens[$i + 3][0] ?? null) === 'word' && array_key_exists($tokens[$i + 3][1], $savedModes)) {
                $mode = $savedModes[$tokens[$i + 3][1]];
                $end = $i + 4;
            } else {
                Guard::fail('restore_failed');
            }
            if (isset($tokens[$end]) && $tokens[$end] !== ['symbol', ',']) {
                Guard::fail('restore_failed');
            }
        }
    }

    private static function checkArtifacts(array $p, array $old): void
    {
        foreach (['capture' => ['staging', 'id', 'capture.json', 'artifact_sha256'], 'copy' => ['separate-copy', 'capture_id', 'verified.json', 'sha256']] as $kind => [$directory, $identity, $receipt, $hash]) {
            if ($old[$kind] === null) {
                continue;
            }
            $id = Guard::id($old[$kind][$identity]);
            $base = $p['root'].'/'.$directory.'/'.$id;
            $artifact = Guard::path($base.'/recovery.ctbk', $p['root']);
            $verified = Guard::json(Guard::path($base.'/'.$receipt, $p['root']));
            $actualHash = is_file($artifact) ? @hash_file('sha256', $artifact) : false;
            if (($verified[$identity] ?? null) !== $id || ! is_string($verified[$hash] ?? null) || ! preg_match('/\A[a-f0-9]{64}\z/D', $verified[$hash]) || $actualHash === false || ! hash_equals($verified[$hash], $actualHash)) {
                Guard::fail();
            }
            Crypto::verify($artifact, StatusStore::key($p, 'recovery'));
        }
    }

    /** Decrypt and inspect using independent custody, without Laravel or a database. */
    public static function inspect(array $p, string $id): array
    {
        Profile::validate($p);
        Guard::id($id);
        $artifact = Guard::path($p['root'].'/separate-copy/'.$id.'/recovery.ctbk', $p['root']);
        $directory = Guard::path($p['root'].'/failure-probes/inspection-'.bin2hex(random_bytes(16)), $p['root'], false);
        if (! mkdir($directory)) {
            Guard::fail('restore_failed');
        }
        Crypto::decrypt($artifact, $directory.'/recovery.zip', StatusStore::key($p, 'recovery'));
        $manifest = self::extract($directory.'/recovery.zip', $directory, $p['root'], $id);

        return ['id' => $id, 'path' => $directory, 'manifest' => $manifest, 'baseline' => Guard::json($directory.'/baseline.json')];
    }

    public static function inventory(PDO $pdo): array
    {
        $tables = $pdo->query('SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
        $out = ['tables' => [], 'triggers' => [], 'routines' => [], 'events' => []];
        foreach ($tables as $table) {
            $name = $table['TABLE_NAME'];
            $quoted = '`'.str_replace('`', '``', $name).'`';
            if ($table['TABLE_TYPE'] === 'BASE TABLE' && $table['ENGINE'] !== 'InnoDB') {
                Guard::fail('capture_failed');
            }
            $ddl = $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM)[1];
            // SHOW CREATE VIEW embeds the source database; a cross-database view is outside this synthetic scope.
            if ($table['TABLE_TYPE'] !== 'BASE TABLE') {
                Guard::fail('capture_failed');
            }
            $rows = $pdo->query('SELECT * FROM '.$quoted)->fetchAll(PDO::FETCH_ASSOC);
            $encoded = array_map(static fn (array $row): string => serialize($row), $rows);
            sort($encoded, SORT_STRING);
            $out['tables'][$name] = ['engine' => $table['ENGINE'], 'count' => count($rows), 'schema_sha256' => hash('sha256', $ddl), 'rows_sha256' => hash('sha256', serialize($encoded))];
        }
        foreach (['triggers' => 'SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, ACTION_STATEMENT, DEFINER FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY TRIGGER_NAME', 'routines' => 'SELECT ROUTINE_NAME, ROUTINE_TYPE, ROUTINE_DEFINITION, DEFINER FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() ORDER BY ROUTINE_NAME', 'events' => 'SELECT EVENT_NAME, EVENT_DEFINITION, DEFINER, STATUS FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE() ORDER BY EVENT_NAME'] as $kind => $sql) {
            $out[$kind] = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
            if ($out[$kind] !== []) {
                // shortcut: this isolated drill has no programmable SQL objects; stop until their restoration has a separate reviewed test.
                Guard::fail('capture_failed');
            }
        }

        return $out;
    }

    private static function emptyTarget(PDO $pdo): void
    {
        foreach (['TABLES' => 'TABLE_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'TRIGGERS' => 'TRIGGER_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $table => $column) {
            if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$column.' = DATABASE()')->fetchColumn() !== 0) {
                Guard::fail('restore_failed');
            }
        }
    }

    private static function files(array $p): array
    {
        $files = [];
        foreach (['release' => 'source_release', 'config' => 'source_config', 'persistent' => 'source_files'] as $prefix => $key) {
            $root = Guard::path($p[$key], $p['root']);
            if (PHP_OS_FAMILY === 'Windows') {
                $probe = Guard::process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-NonInteractive', '-Command', '$ErrorActionPreference="Stop"; @(Get-ChildItem -LiteralPath \''.$root.'\' -Force -Recurse -Attributes ReparsePoint).Count']);
                if ($probe['code'] !== 0 || trim($probe['output']) !== '0') {
                    Guard::fail('capture_failed');
                }
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $path = Guard::normalized($file->getPathname());
                clearstatcache(true, $path);
                $real = realpath($path);
                // The root and reparse inventory were checked once; resolve each file again to detect escapes.
                if (! str_starts_with($path, $root.'/') || is_link($path) || $real === false || strcasecmp(Guard::normalized($real), $path) !== 0 || ! $file->isFile()) {
                    Guard::fail('capture_failed');
                }
                $relative = $prefix.'/'.substr($path, strlen($root) + 1);
                self::entry($relative);
                if ($prefix === 'release' && preg_match('~^release/(?:\.env(?:\.[^/]+)?|storage|logs)(?:/|$)|(?:^|/)(?:\.git|node_modules)(?:/|$)|^release/bootstrap/cache/|^release/public/hot$~i', $relative)) {
                    Guard::fail('capture_failed');
                }
                $files[$relative] = self::file($path);
            }
        }
        ksort($files, SORT_STRING);

        return $files;
    }

    private static function file(string $path): array
    {
        $size = filesize($path);
        $hash = hash_file('sha256', $path);
        if ($size === false || $hash === false) {
            Guard::fail('capture_failed');
        }

        return ['path' => $path, 'size' => $size, 'sha256' => $hash];
    }

    public static function entry(string $name): void
    {
        if (! preg_match('~\A(?:manifest\.json|database\.sql|baseline\.json|(?:release|config|persistent)/[^\\\\:\x00-\x1f]+)\z~D', $name) || preg_match('~(?:^|/)(?:\.|\.\.)(?:/|$)|[. ](?:/|$)|//~', $name) || preg_match('~(?:^|/)(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|/|$)~i', $name)) {
            Guard::fail('restore_failed');
        }
    }

    public static function extract(string $archive, string $directory, string $root, string $id): array
    {
        Guard::path($directory, $root);
        $zip = new ZipArchive;
        if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
            Guard::fail('restore_failed');
        }
        try {
            $raw = $zip->getFromName('manifest.json');
            if ($raw === false || strlen($raw) > 16777216) {
                Guard::fail('restore_failed');
            }
            $manifest = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
            Guard::keys($manifest, ['version', 'environment', 'capture_id', 'captured_at', 'files']);
            if ($manifest['version'] !== 1 || $manifest['environment'] !== BackupStatus::ENVIRONMENT || $manifest['capture_id'] !== $id || ! is_array($manifest['files']) || ! isset($manifest['files']['database.sql'], $manifest['files']['baseline.json'])) {
                Guard::fail('restore_failed');
            }
            $seen = [];
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                self::entry($name);
                if (isset($seen[strtolower($name)])) {
                    Guard::fail('restore_failed');
                }
                $seen[strtolower($name)] = true;
                $zip->getExternalAttributesIndex($i, $system, $attributes);
                $type = ($attributes >> 16) & 0170000;
                if (($type !== 0 && $type !== 0100000) || ($attributes & 0x400) !== 0) {
                    Guard::fail('restore_failed');
                }
                if ($name !== 'manifest.json') {
                    if (! isset($manifest['files'][$name])) {
                        Guard::fail('restore_failed');
                    }
                    Guard::keys($manifest['files'][$name], ['size', 'sha256']);
                    $expected = $manifest['files'][$name];
                    if (! is_int($expected['size']) || $expected['size'] < 0 || $expected['size'] !== $stat['size'] || ! is_string($expected['sha256']) || ! preg_match('/\A[a-f0-9]{64}\z/D', $expected['sha256'])) {
                        Guard::fail('restore_failed');
                    }
                }
                $entries[] = $name;
            }
            if (count($entries) !== count($manifest['files']) + 1) {
                Guard::fail('restore_failed');
            }
            foreach ($entries as $name) {
                $destination = Guard::path($directory.'/'.$name, $root, false);
                if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0700, true)) {
                    Guard::fail('restore_failed');
                }
                Guard::path(dirname($destination), $root);
                $input = $zip->getStream($name);
                $output = fopen($destination, 'xb');
                if ($input === false || $output === false) {
                    Guard::fail('restore_failed');
                }
                try {
                    if (stream_copy_to_stream($input, $output) === false) {
                        Guard::fail('restore_failed');
                    }
                } finally {
                    fclose($input);
                    fclose($output);
                }
                if ($name !== 'manifest.json' && (filesize($destination) !== $manifest['files'][$name]['size'] || ! hash_equals($manifest['files'][$name]['sha256'], hash_file('sha256', $destination)))) {
                    Guard::fail('restore_failed');
                }
            }

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    private static function copyNew(string $source, string $destination): void
    {
        $input = fopen($source, 'rb');
        $output = fopen($destination, 'xb');
        if ($input === false || $output === false) {
            Guard::fail('copy_failed');
        }
        try {
            if (stream_copy_to_stream($input, $output) === false || ! fflush($output)) {
                Guard::fail('copy_failed');
            }
        } finally {
            fclose($input);
            fclose($output);
        }
    }

    private static function native(array $argv, string $stderr, callable $heartbeat): void
    {
        $pipes = [];
        $process = proc_open($argv, [0 => ['pipe', 'r'], 1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'wb'], 2 => ['file', $stderr, 'xb']], $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process)) {
            Guard::fail();
        }
        fclose($pipes[0]);
        try {
            do {
                $heartbeat();
                $state = proc_get_status($process);
                if ($state['running']) {
                    usleep(200000);
                }
            } while ($state['running']);
            $exit = $state['exitcode'];
        } catch (\Throwable $e) {
            proc_terminate($process);
            throw $e;
        } finally {
            $closed = proc_close($process);
        }
        if (($exit < 0 ? $closed : $exit) !== 0 || filesize($stderr) !== 0) {
            Guard::fail();
        }
    }
}

final class Profile
{
    public static function root(): string
    {
        return 'C:/Users/admin/Downloads/Capstone_CaseTrack/CaseTrack/tmp/backup-recovery-20261129';
    }

    public static function load(string $path): array
    {
        Guard::path($path, self::root());
        $p = Guard::json($path);
        self::validate($p);

        return $p;
    }

    public static function validate(array $p): void
    {
        Guard::keys($p, ['version', 'environment', 'root', 'source', 'target', 'application', 'tools', 'source_release', 'source_config', 'source_files', 'keys']);
        if ($p['version'] !== 1 || $p['environment'] !== BackupStatus::ENVIRONMENT || $p['root'] !== self::root()) {
            Guard::fail();
        }
        Guard::path($p['root'], $p['root']);
        foreach (['source' => [3318, 'casetrack_backup_source'], 'target' => [3319, 'casetrack_backup_restore']] as $side => [$port, $database]) {
            Guard::keys($p[$side], ['host', 'port', 'database', 'user', 'password', 'pid']);
            if ($p[$side]['host'] !== '127.0.0.1' || $p[$side]['port'] !== $port || $p[$side]['database'] !== $database || $p[$side]['user'] !== 'root' || ! is_string($p[$side]['password']) || str_contains($p[$side]['password'], "\n") || str_contains($p[$side]['password'], "\r") || ! is_int($p[$side]['pid']) || $p[$side]['pid'] < 1) {
                Guard::fail();
            }
        }
        if ($p['source']['pid'] === $p['target']['pid']) {
            Guard::fail();
        }
        self::application($p['application']);
        Guard::keys($p['tools'], ['dump', 'client']);
        if ($p['tools'] != ['dump' => 'C:/xampp/mysql/bin/mysqldump.exe', 'client' => 'C:/xampp/mysql/bin/mysql.exe']) {
            Guard::fail();
        }
        foreach (['source_release' => '/source-app/release', 'source_config' => '/source-app/config', 'source_files' => '/source-app/persistent'] as $key => $suffix) {
            if ($p[$key] !== $p['root'].$suffix) {
                Guard::fail();
            }
            Guard::path($p[$key], $p['root'], false);
        }
        Guard::keys($p['keys'], ['primary', 'recovery', 'signing', 'public']);
        foreach (['primary' => '/keys-primary/backup.key', 'recovery' => '/keys-recovery/backup.key', 'signing' => '/keys-primary/status.secret', 'public' => '/keys-recovery/status.public'] as $key => $suffix) {
            if ($p['keys'][$key] !== $p['root'].$suffix) {
                Guard::fail();
            }
            Guard::path($p['keys'][$key], $p['root'], false);
        }
        foreach (['staging', 'separate-copy', 'evidence', 'status', 'failure-probes', 'source-db', 'restore-db', 'restore-app'] as $directory) {
            Guard::path($p['root'].'/'.$directory, $p['root'], ! in_array($directory, ['source-db', 'restore-db', 'restore-app'], true));
        }
    }

    private static function application(mixed $application): void
    {
        Guard::keys($application, ['user', 'source_password', 'target_password']);
        if ($application['user'] !== 'casetrack_app') {
            Guard::fail();
        }
        foreach (['source_password', 'target_password'] as $key) {
            if (! is_string($application[$key]) || ! preg_match('/\A[a-f0-9]{48}\z/D', $application[$key])) {
                Guard::fail();
            }
        }
    }

    public static function connect(array $p, string $side): PDO
    {
        self::validate($p);
        if (! in_array($side, ['source', 'target'], true)) {
            Guard::fail();
        }
        $s = $p[$side];
        $home = $p['root'].($side === 'source' ? '/source-db' : '/restore-db');
        $datadir = Guard::path($home.'/data', $p['root']);
        $marker = Guard::json(Guard::path($home.'/synthetic-marker.json', $p['root']));
        Guard::keys($marker, ['environment', 'role', 'pid', 'port', 'database', 'datadir']);
        if ($marker != ['environment' => $p['environment'], 'role' => $side, 'pid' => $s['pid'], 'port' => $s['port'], 'database' => $s['database'], 'datadir' => $datadir]) {
            Guard::fail();
        }
        $pid = $s['pid'];
        $identity = Guard::process(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-NonInteractive', '-Command', '(Get-CimInstance Win32_Process -Filter "ProcessId = '.$pid.'" | Select-Object ExecutablePath,CommandLine | ConvertTo-Json -Compress)']);
        $process = json_decode($identity['output'], true);
        if ($identity['code'] !== 0 || ! is_array($process) || strcasecmp(Guard::normalized($process['ExecutablePath'] ?? ''), 'C:/xampp/mysql/bin/mysqld.exe') !== 0 || ! str_contains(Guard::normalized($process['CommandLine'] ?? ''), $home.'/my.ini')) {
            Guard::fail();
        }
        try {
            $pdo = new PDO('mysql:host=127.0.0.1;port='.$s['port'].';dbname='.$s['database'].';charset=utf8mb4', $s['user'], $s['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_STRINGIFY_FETCHES => true]);
            $actual = $pdo->query('SELECT DATABASE() AS db, @@port AS port, @@datadir AS datadir, @@pid_file AS pid_file, @@event_scheduler AS scheduler, @@skip_name_resolve AS skip_dns, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
            $pidFile = Guard::path(rtrim(Guard::normalized($actual['pid_file']), '/'), $home);
            if ((int) $actual['skip_dns'] !== 1 || $actual['db'] !== $s['database'] || (int) $actual['port'] !== $s['port'] || strcasecmp(rtrim(Guard::normalized($actual['datadir']), '/'), $datadir) !== 0 || trim(file_get_contents($pidFile)) !== (string) $pid || ! in_array(strtoupper($actual['scheduler']), ['OFF', 'DISABLED'], true) || ! str_starts_with($actual['version'], '10.4.')) {
                Guard::fail();
            }
            $databases = $pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($databases, ['information_schema', 'mysql', 'performance_schema', 'sys', $s['database']])) {
                Guard::fail();
            }

            return $pdo;
        } catch (\Throwable) {
            Guard::fail();
        }
    }

    public static function clientOptions(array $p, string $side): string
    {
        $path = Guard::path($p['root'].($side === 'source' ? '/source-db' : '/restore-db').'/client.cnf', $p['root']);
        $options = parse_ini_file($path, true, INI_SCANNER_RAW);
        if (! is_array($options) || array_keys($options) !== ['client']) {
            Guard::fail();
        }
        Guard::keys($options['client'], ['host', 'port', 'user', 'password', 'protocol', 'default-character-set']);
        $c = $options['client'];
        if ($c['host'] !== '127.0.0.1' || (string) $c['port'] !== (string) $p[$side]['port'] || $c['user'] !== $p[$side]['user'] || $c['password'] !== $p[$side]['password'] || $c['protocol'] !== 'tcp' || $c['default-character-set'] !== 'utf8mb4') {
            Guard::fail();
        }

        return $path;
    }
}

final class StatusStore
{
    public static function bootstrap(array $p, array $payload, string $baselineEvidence): array
    {
        Profile::validate($p);
        if (glob($p['root'].'/evidence/status-baseline-*.json') !== []) {
            Guard::fail();
        }
        Guard::path($baselineEvidence, $p['root'].'/evidence');
        if (filesize($baselineEvidence) < 1) {
            Guard::fail();
        }

        return self::locked($p, function (string $state) use ($p, $payload, $baselineEvidence): array {
            if (file_exists($state)) {
                Guard::fail();
            }
            $envelope = BackupStatus::sign($payload, self::key($p, 'signing'));
            $accepted = BackupStatus::verify($envelope, self::key($p, 'public'), $p['environment']);
            Guard::writeNew($p['root'].'/evidence/status-baseline-'.bin2hex(random_bytes(16)).'.json', json_encode(['sha256' => hash_file('sha256', $baselineEvidence), 'state_sha256' => hash('sha256', $envelope), 'initialized_at' => gmdate('Y-m-d\TH:i:s\Z')], JSON_THROW_ON_ERROR));
            Guard::writeNew($state, $envelope);

            return $accepted;
        });
    }

    public static function read(array $p): array
    {
        $state = Guard::path($p['root'].'/status/state.json', $p['root']);

        return BackupStatus::verify(file_get_contents($state), self::key($p, 'public'), $p['environment']);
    }

    /** Null event fields mean no new result; neither checks nor failures erase history. */
    public static function publish(array $p, array $payload): array
    {
        return self::locked($p, function (string $state) use ($p, $payload): array {
            $old = self::read($p);
            foreach (['capture', 'copy', 'drill', 'failure'] as $kind) {
                if (($payload[$kind] ?? null) === null) {
                    $payload[$kind] = $old[$kind];
                }
            }
            $envelope = BackupStatus::sign($payload, self::key($p, 'signing'));

            return self::accept($p, $state, $old, $envelope);
        });
    }

    public static function ingest(array $p, string $envelope): array
    {
        return self::locked($p, fn (string $state): array => self::accept($p, $state, self::read($p), $envelope));
    }

    private static function accept(array $p, string $state, array $old, string $envelope): array
    {
        $next = BackupStatus::verify($envelope, self::key($p, 'public'), $p['environment']);
        if ($next === $old) {
            return $old;
        }
        self::transition($old, $next);
        $temporary = $p['root'].'/status/state-'.bin2hex(random_bytes(16)).'.partial';
        Guard::writeNew($temporary, $envelope);
        if (! rename($temporary, $state)) {
            Guard::fail();
        }

        return $next;
    }

    public static function transition(array $old, array $next): void
    {
        if ($next['sequence'] <= $old['sequence'] || $next['result_id'] === $old['result_id'] || $next['checked_at'] < $old['checked_at']) {
            Guard::fail();
        }
        foreach (['capture' => 'completed_at', 'copy' => 'verified_at', 'drill' => 'accepted_at', 'failure' => 'at'] as $kind => $time) {
            $identity = in_array($kind, ['copy', 'drill'], true) ? 'capture_id' : 'id';
            if ($old[$kind] !== null && ($next[$kind] === null || $next[$kind][$time] < $old[$kind][$time] || $next[$kind][$identity] === $old[$kind][$identity] && $next[$kind] !== $old[$kind])) {
                Guard::fail();
            }
        }
    }

    public static function result(array $p, array $events = []): array
    {
        $old = self::read($p);

        return array_replace(['version' => 1, 'environment' => $p['environment'], 'producer' => 'casetrack-operator', 'sequence' => $old['sequence'] + 1, 'result_id' => bin2hex(random_bytes(16)), 'checked_at' => gmdate('Y-m-d\TH:i:s\Z'), 'capture' => null, 'copy' => null, 'drill' => null, 'failure' => null], $events);
    }

    public static function key(array $p, string $name): string
    {
        return file_get_contents(Guard::path($p['keys'][$name], $p['root']));
    }

    private static function locked(array $p, callable $operation): array
    {
        Profile::validate($p);
        $lock = fopen(Guard::path($p['root'].'/status/operator.lock', $p['root'], false), 'c+b');
        if ($lock === false || ! flock($lock, LOCK_EX)) {
            Guard::fail();
        }
        try {
            return $operation(Guard::path($p['root'].'/status/state.json', $p['root'], false));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

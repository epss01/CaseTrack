<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

class ColumnEncryption
{
    private const MAX_ROW_RETRIES = 3;

    /**
     * Authoritative inventory of application-encrypted database columns.
     *
     * @var array<string, array<string, array{value_type: 'string'|'int', nullable: bool, original_max_length?: int}>>
     */
    public const COLUMNS = [
        'cases' => [
            'case_title' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
            'incident_details' => ['value_type' => 'string', 'nullable' => false],
            'action_taken' => ['value_type' => 'string', 'nullable' => true],
            'source_info' => ['value_type' => 'string', 'nullable' => true, 'original_max_length' => 255],
        ],
        'victims' => [
            'name' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
            'age' => ['value_type' => 'int', 'nullable' => true],
            'status' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
            'sector' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
        ],
        'respondents' => [
            'name' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
            'age' => ['value_type' => 'int', 'nullable' => true],
            'status' => ['value_type' => 'string', 'nullable' => true, 'original_max_length' => 255],
            'sector' => ['value_type' => 'string', 'nullable' => true, 'original_max_length' => 255],
        ],
        'complainants' => [
            'name' => ['value_type' => 'string', 'nullable' => false, 'original_max_length' => 255],
        ],
        'case_timelines' => [
            'date_submitted_to' => ['value_type' => 'string', 'nullable' => true, 'original_max_length' => 255],
        ],
        'audit_logs' => [
            'notes' => ['value_type' => 'string', 'nullable' => true],
        ],
    ];

    public static function looksLikePayload(string $value): bool
    {
        $decoded = base64_decode($value, true);

        if ($decoded === false) {
            return false;
        }

        $json = json_decode($decoded, true);

        return is_array($json)
            && is_string($json['iv'] ?? null) && $json['iv'] !== ''
            && is_string($json['value'] ?? null) && $json['value'] !== ''
            && is_string($json['mac'] ?? null) && $json['mac'] !== '';
    }

    public static function primaryEncrypter(): Encrypter
    {
        $key = (string) config('app.key');
        $cipher = (string) config('app.cipher', 'AES-256-CBC');

        if (Str::startsWith($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded === false) {
                throw new RuntimeException('Configured APP_KEY is not valid base64.');
            }
            $key = $decoded;
        }

        return new Encrypter($key, $cipher);
    }

    public static function tryDecrypt(string $value): ?string
    {
        if (! self::looksLikePayload($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function encryptPlaintextColumns(int $chunkSize = 200): void
    {
        foreach (self::COLUMNS as $table => $columnSpecs) {
            $columns = self::existingColumnsFor($table, $columnSpecs);
            if ($columns === []) {
                continue;
            }
            $lastId = 0;

            while (true) {
                // Lock rows inside each chunk transaction so concurrent edits cannot be overwritten.
                $processed = DB::transaction(function () use ($table, $columns, $chunkSize, &$lastId): int {
                    $rows = DB::table($table)
                        ->select(array_merge(['id'], $columns))
                        ->where('id', '>', $lastId)
                        ->orderBy('id')
                        ->limit($chunkSize)
                        ->lockForUpdate()
                        ->get();

                    if ($rows->isEmpty()) {
                        return 0;
                    }

                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        $lastId = $id;
                        self::applyRowTransformWithCas(
                            $table,
                            $id,
                            $columns,
                            $row,
                            static function (object $currentRow) use ($columns): array {
                                $updates = [];
                                $expected = [];

                                foreach ($columns as $column) {
                                    $raw = $currentRow->{$column};

                                    if ($raw === null) {
                                        continue;
                                    }

                                    $stringValue = (string) $raw;

                                    // Skip rows already encrypted with active keys so interrupted backfills resume safely.
                                    if (self::tryDecrypt($stringValue) !== null) {
                                        continue;
                                    }

                                    $expected[$column] = $raw;
                                    $updates[$column] = Crypt::encryptString($stringValue);
                                }

                                return [$expected, $updates];
                            }
                        );
                    }

                    return $rows->count();
                });

                if ($processed < $chunkSize) {
                    break;
                }
            }
        }

        self::assertNoPlaintextRemaining($chunkSize);
    }

    public static function assertNoPlaintextRemaining(int $chunkSize = 200): void
    {
        foreach (self::COLUMNS as $table => $columnSpecs) {
            $columns = self::existingColumnsFor($table, $columnSpecs);
            if ($columns === []) {
                continue;
            }
            $lastId = 0;

            while (true) {
                $rows = DB::table($table)
                    ->select(array_merge(['id'], $columns))
                    ->where('id', '>', $lastId)
                    ->orderBy('id')
                    ->limit($chunkSize)
                    ->get();

                if ($rows->isEmpty()) {
                    break;
                }

                foreach ($rows as $row) {
                    $lastId = (int) $row->id;

                    foreach ($columns as $column) {
                        $raw = $row->{$column};

                        if ($raw === null) {
                            continue;
                        }

                        if (self::tryDecrypt((string) $raw) === null) {
                            throw new RuntimeException(
                                "Unencrypted value remained in {$table}.{$column}#{$row->id} after backfill. Stop legacy writers and re-run migrations."
                            );
                        }
                    }
                }

                if ($rows->count() < $chunkSize) {
                    break;
                }
            }
        }
    }

    public static function decryptColumnsForRollback(int $chunkSize = 200): void
    {
        foreach (self::COLUMNS as $table => $columnSpecs) {
            $columns = self::existingColumnsFor($table, $columnSpecs);
            if ($columns === []) {
                continue;
            }
            $lastId = 0;

            while (true) {
                $processed = DB::transaction(function () use ($table, $columnSpecs, $columns, $chunkSize, &$lastId): int {
                    $rows = DB::table($table)
                        ->select(array_merge(['id'], $columns))
                        ->where('id', '>', $lastId)
                        ->orderBy('id')
                        ->limit($chunkSize)
                        ->lockForUpdate()
                        ->get();

                    if ($rows->isEmpty()) {
                        return 0;
                    }

                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        $lastId = $id;
                        self::applyRowTransformWithCas(
                            $table,
                            $id,
                            $columns,
                            $row,
                            static function (object $currentRow) use ($table, $id, $columnSpecs, $columns): array {
                                $updates = [];
                                $expected = [];

                                foreach ($columns as $column) {
                                    $raw = $currentRow->{$column};

                                    if ($raw === null) {
                                        continue;
                                    }

                                    $stringValue = (string) $raw;
                                    $plain = self::decryptOrValidatePlaintext($table, $id, $column, $stringValue);
                                    $spec = $columnSpecs[$column];

                                    if ($spec['value_type'] === 'int') {
                                        if (preg_match('/^\d+$/D', $plain) !== 1 || (int) $plain > 255) {
                                            throw new RuntimeException("Cannot roll back {$table}.{$column}#{$id}: value does not fit unsignedTinyInteger.");
                                        }
                                        $plain = (int) $plain;
                                    } elseif (isset($spec['original_max_length']) && mb_strlen($plain, 'UTF-8') > $spec['original_max_length']) {
                                        throw new RuntimeException("Cannot roll back {$table}.{$column}#{$id}: value exceeds {$spec['original_max_length']} characters.");
                                    }

                                    if ($plain !== $raw) {
                                        $expected[$column] = $raw;
                                        $updates[$column] = $plain;
                                    }
                                }

                                return [$expected, $updates];
                            }
                        );
                    }

                    return $rows->count();
                });

                if ($processed < $chunkSize) {
                    break;
                }
            }
        }
    }

    /**
     * Re-encrypts database column ciphertexts under the current APP_KEY.
     *
     * @return array{
     *     tables: array<string, array{rows: int, reencrypted: int, already_current: int, nulls: int}>,
     *     total_rows: int,
     *     total_reencrypted: int,
     *     total_already_current: int,
     *     total_nulls: int
     * }
     */
    public static function reencryptAll(bool $force = false, bool $dryRun = false, int $chunkSize = 200): array
    {
        $primary = self::primaryEncrypter();
        $summary = [
            'tables' => [],
            'total_rows' => 0,
            'total_reencrypted' => 0,
            'total_already_current' => 0,
            'total_nulls' => 0,
        ];

        foreach (self::COLUMNS as $table => $columnSpecs) {
            $columns = self::existingColumnsFor($table, $columnSpecs);
            if ($columns === []) {
                continue;
            }
            $tableStats = ['rows' => 0, 'reencrypted' => 0, 'already_current' => 0, 'nulls' => 0];
            $lastId = 0;

            while (true) {
                $processChunk = function () use ($table, $columns, $chunkSize, $primary, $force, $dryRun, &$lastId, &$tableStats): int {
                    $query = DB::table($table)
                        ->select(array_merge(['id'], $columns))
                        ->where('id', '>', $lastId)
                        ->orderBy('id')
                        ->limit($chunkSize);

                    if (! $dryRun) {
                        $query->lockForUpdate();
                    }

                    $rows = $query->get();

                    if ($rows->isEmpty()) {
                        return 0;
                    }

                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        $lastId = $id;
                        $tableStats['rows']++;

                        if ($dryRun) {
                            $counts = self::planRowReencryption($table, $id, $columns, $row, $primary, $force, false);
                            $tableStats['nulls'] += $counts['nulls'];
                            $tableStats['already_current'] += $counts['already_current'];
                            $tableStats['reencrypted'] += $counts['reencrypted'];

                            continue;
                        }

                        $finalCounts = ['nulls' => 0, 'already_current' => 0, 'reencrypted' => 0];
                        self::applyRowTransformWithCas(
                            $table,
                            $id,
                            $columns,
                            $row,
                            static function (object $currentRow) use ($table, $id, $columns, $primary, $force, &$finalCounts): array {
                                $plan = self::planRowReencryption($table, $id, $columns, $currentRow, $primary, $force, true);
                                $finalCounts = [
                                    'nulls' => $plan['nulls'],
                                    'already_current' => $plan['already_current'],
                                    'reencrypted' => $plan['reencrypted'],
                                ];

                                return [$plan['expected'], $plan['updates']];
                            }
                        );

                        $tableStats['nulls'] += $finalCounts['nulls'];
                        $tableStats['already_current'] += $finalCounts['already_current'];
                        $tableStats['reencrypted'] += $finalCounts['reencrypted'];
                    }

                    return $rows->count();
                };

                $processed = $dryRun ? $processChunk() : DB::transaction($processChunk);

                if ($processed < $chunkSize) {
                    break;
                }
            }

            $summary['tables'][$table] = $tableStats;
            $summary['total_rows'] += $tableStats['rows'];
            $summary['total_reencrypted'] += $tableStats['reencrypted'];
            $summary['total_already_current'] += $tableStats['already_current'];
            $summary['total_nulls'] += $tableStats['nulls'];
        }

        return $summary;
    }

    /**
     * @param  list<string>  $columns
     * @return array{expected: array<string, mixed>, updates: array<string, string>, nulls: int, already_current: int, reencrypted: int}
     */
    private static function planRowReencryption(
        string $table,
        int $id,
        array $columns,
        object $row,
        Encrypter $primary,
        bool $force,
        bool $encrypt
    ): array {
        $expected = [];
        $updates = [];
        $nulls = 0;
        $alreadyCurrent = 0;
        $reencrypted = 0;

        foreach ($columns as $column) {
            $raw = $row->{$column};

            if ($raw === null) {
                $nulls++;

                continue;
            }

            $ciphertext = (string) $raw;

            if (! self::looksLikePayload($ciphertext)) {
                throw new RuntimeException(
                    "Unencrypted or malformed value encountered in {$table}.{$column}#{$id}. Run migrations before re-encrypting."
                );
            }

            $isCurrentKey = false;

            try {
                $plain = $primary->decryptString($ciphertext);
                $isCurrentKey = true;
            } catch (DecryptException) {
                try {
                    $plain = Crypt::decryptString($ciphertext);
                } catch (DecryptException $exception) {
                    throw new RuntimeException(
                        "Failed to decrypt {$table}.{$column}#{$id}. Ensure the prior key is listed in APP_PREVIOUS_KEYS.",
                        0,
                        $exception
                    );
                }
            }

            if ($isCurrentKey && ! $force) {
                $alreadyCurrent++;

                continue;
            }

            $reencrypted++;

            if ($encrypt) {
                $expected[$column] = $raw;
                $updates[$column] = $primary->encryptString($plain);
            }
        }

        return [
            'expected' => $expected,
            'updates' => $updates,
            'nulls' => $nulls,
            'already_current' => $alreadyCurrent,
            'reencrypted' => $reencrypted,
        ];
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(object): array{0: array<string, mixed>, 1: array<string, mixed>}  $buildUpdates
     */
    private static function applyRowTransformWithCas(
        string $table,
        int $id,
        array $columns,
        object $row,
        callable $buildUpdates
    ): void {
        $current = $row;

        for ($attempt = 1; $attempt <= self::MAX_ROW_RETRIES; $attempt++) {
            [$expected, $updates] = $buildUpdates($current);

            if ($updates === []) {
                return;
            }

            // Guard the write against concurrent changes even on drivers without row-level FOR UPDATE locks.
            $query = DB::table($table)->where('id', $id);

            foreach ($expected as $column => $rawValue) {
                if ($rawValue === null) {
                    $query->whereNull($column);
                } else {
                    $query->where($column, $rawValue);
                }
            }

            if ($query->update($updates) === 1) {
                return;
            }

            $fresh = DB::table($table)
                ->select(array_merge(['id'], $columns))
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return;
            }

            $current = $fresh;
        }

        throw new RuntimeException("Row {$table}#{$id} changed concurrently during encryption update; retry during a quiet window.");
    }

    /**
     * Skip columns added by later migrations when earlier encryption migrations run during fresh installs.
     *
     * @param  array<string, array{value_type: 'string'|'int', nullable: bool, original_max_length?: int}>  $columnSpecs
     * @return list<string>
     */
    private static function existingColumnsFor(string $table, array $columnSpecs): array
    {
        if (! Schema::hasTable($table)) {
            return [];
        }

        return array_values(array_filter(
            array_keys($columnSpecs),
            static fn (string $column): bool => Schema::hasColumn($table, $column)
        ));
    }

    private static function decryptOrValidatePlaintext(string $table, int $id, string $column, string $value): string
    {
        if (! self::looksLikePayload($value)) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException $exception) {
            throw new RuntimeException(
                "Cannot decrypt {$table}.{$column}#{$id} during rollback. Verify APP_KEY and APP_PREVIOUS_KEYS.",
                0,
                $exception
            );
        }
    }
}

<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Removes expired ephemeral framework and idempotency rows without touching
 * case records, timelines, user accounts, or audit logs.
 */
class EphemeralDataPruner
{
    public const DEFAULT_RECEIPT_RETENTION_DAYS = 30;

    public const MAX_RECEIPT_RETENTION_DAYS = 3650;

    public const DEFAULT_CHUNK_SIZE = 500;

    /**
     * @return array{
     *     receipts: int,
     *     cache: int,
     *     cache_locks: int,
     *     cache_skipped: bool,
     *     dry_run: bool,
     * }
     */
    public function prune(
        ?CarbonImmutable $now = null,
        int $receiptRetentionDays = self::DEFAULT_RECEIPT_RETENTION_DAYS,
        bool $dryRun = false,
        int $chunkSize = self::DEFAULT_CHUNK_SIZE,
    ): array {
        if ($receiptRetentionDays < 1 || $receiptRetentionDays > self::MAX_RECEIPT_RETENTION_DAYS) {
            throw new InvalidArgumentException('Receipt retention days must be between 1 and '.self::MAX_RECEIPT_RETENTION_DAYS.'.');
        }

        if ($chunkSize < 1) {
            throw new InvalidArgumentException('Chunk size must be at least 1.');
        }

        $now = ($now ?? CarbonImmutable::now())->setTimezone((string) config('app.timezone', 'UTC'));
        $receiptCutoff = $now->subDays($receiptRetentionDays)->format('Y-m-d H:i:s');
        $receipts = $this->pruneSubmissionReceipts($receiptCutoff, $dryRun, $chunkSize);

        $defaultStore = config('cache.default');
        $storeConfig = is_string($defaultStore) ? config("cache.stores.{$defaultStore}") : null;
        $usesDatabaseCache = is_array($storeConfig) && ($storeConfig['driver'] ?? null) === 'database';

        if (! $usesDatabaseCache) {
            return [
                'receipts' => $receipts,
                'cache' => 0,
                'cache_locks' => 0,
                'cache_skipped' => true,
                'dry_run' => $dryRun,
            ];
        }

        $cacheConnection = ($storeConfig['connection'] ?? null) ?: null;
        $cacheTable = ($storeConfig['table'] ?? null) ?: 'cache';
        $lockConnection = ($storeConfig['lock_connection'] ?? null) ?: $cacheConnection;
        $lockTable = ($storeConfig['lock_table'] ?? null) ?: 'cache_locks';
        $timestamp = $now->getTimestamp();

        return [
            'receipts' => $receipts,
            'cache' => $this->pruneExpiredCacheTable($cacheConnection, $cacheTable, $timestamp, $dryRun, $chunkSize),
            'cache_locks' => $this->pruneExpiredCacheTable($lockConnection, $lockTable, $timestamp, $dryRun, $chunkSize),
            'cache_skipped' => false,
            'dry_run' => $dryRun,
        ];
    }

    private function pruneSubmissionReceipts(string $cutoff, bool $dryRun, int $chunkSize): int
    {
        if ($dryRun) {
            return (int) DB::table('submission_receipts')
                ->whereNotNull('completed_at')
                ->where('completed_at', '<', $cutoff)
                ->count();
        }

        $deleted = 0;

        while (true) {
            $ids = DB::table('submission_receipts')
                ->whereNotNull('completed_at')
                ->where('completed_at', '<', $cutoff)
                ->limit($chunkSize)
                ->pluck('id')
                ->all();

            if ($ids === []) {
                break;
            }

            // Re-check the cutoff in DELETE so only eligible completed rows are removed.
            $batchDeleted = DB::table('submission_receipts')
                ->whereIn('id', $ids)
                ->whereNotNull('completed_at')
                ->where('completed_at', '<', $cutoff)
                ->delete();

            $deleted += $batchDeleted;

            if ($batchDeleted === 0) {
                break;
            }
        }

        return $deleted;
    }

    private function pruneExpiredCacheTable(?string $connectionName, string $table, int $timestamp, bool $dryRun, int $chunkSize): int
    {
        $connection = DB::connection($connectionName);

        if ($dryRun) {
            return (int) $connection->table($table)
                ->where('expiration', '<=', $timestamp)
                ->count();
        }

        $deleted = 0;

        while (true) {
            $keys = $connection->table($table)
                ->where('expiration', '<=', $timestamp)
                ->limit($chunkSize)
                ->pluck('key')
                ->all();

            if ($keys === []) {
                break;
            }

            // Re-check expiration so a key refreshed by a concurrent request is kept.
            $batchDeleted = $connection->table($table)
                ->whereIn('key', $keys)
                ->where('expiration', '<=', $timestamp)
                ->delete();

            $deleted += $batchDeleted;

            if ($batchDeleted === 0) {
                break;
            }
        }

        return $deleted;
    }
}

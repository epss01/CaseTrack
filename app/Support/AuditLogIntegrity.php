<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class AuditLogIntegrity
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    public const CHAIN_STATE_ID = 1;

    public const MIN_HMAC_KEY_BYTES = 32;

    private const MAX_VERIFY_CATCHUP_PASSES = 5;

    public static function hmacKey(): string
    {
        $configured = (string) config('app.audit_hmac_key', '');

        if ($configured !== '') {
            $key = self::decodeKeyMaterial($configured, 'CASETRACK_AUDIT_HMAC_KEY');

            if (strlen($key) < self::MIN_HMAC_KEY_BYTES) {
                throw new RuntimeException('CASETRACK_AUDIT_HMAC_KEY must be at least '.self::MIN_HMAC_KEY_BYTES.' bytes.');
            }

            return $key;
        }

        if (app()->environment('production')) {
            throw new RuntimeException('CASETRACK_AUDIT_HMAC_KEY must be configured in production.');
        }

        $appKey = (string) config('app.key', '');

        if ($appKey === '') {
            throw new RuntimeException('Neither CASETRACK_AUDIT_HMAC_KEY nor APP_KEY is configured.');
        }

        return self::decodeKeyMaterial($appKey, 'APP_KEY');
    }

    public static function computeRowHash(
        ?int $userId,
        ?int $targetUserId,
        ?int $caseId,
        string $actionPerformed,
        ?string $plaintextNotes,
        string $timestamp,
        string $prevHash,
    ): string {
        // Hash canonical plaintext fields so APP_KEY rotation/re-encryption never invalidates the chain.
        $payload = json_encode([
            'v' => 1,
            'user_id' => $userId,
            'target_user_id' => $targetUserId,
            'case_id' => $caseId,
            'action_performed' => $actionPerformed,
            'notes' => $plaintextNotes,
            'timestamp' => $timestamp,
            'prev_hash' => $prevHash,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', $payload, self::hmacKey());
    }

    public static function ensureChainStateRow(): object
    {
        $state = DB::table('audit_log_chain_state')
            ->where('id', self::CHAIN_STATE_ID)
            ->lockForUpdate()
            ->first();

        if ($state !== null) {
            return $state;
        }

        DB::table('audit_log_chain_state')->insertOrIgnore([
            'id' => self::CHAIN_STATE_ID,
            'last_audit_id' => null,
            'last_row_hash' => self::GENESIS_HASH,
        ]);

        $locked = DB::table('audit_log_chain_state')
            ->where('id', self::CHAIN_STATE_ID)
            ->lockForUpdate()
            ->first();

        if ($locked === null) {
            throw new RuntimeException('Unable to lock audit_log_chain_state.');
        }

        return $locked;
    }

    public static function backfillExistingRows(int $chunkSize = 500): void
    {
        DB::transaction(function () use ($chunkSize): void {
            self::ensureChainStateRow();

            $prevHash = self::GENESIS_HASH;
            $lastAuditId = null;
            $cursorId = 0;

            while (true) {
                $rows = DB::table('audit_logs')
                    ->select(['id', 'user_id', 'target_user_id', 'case_id', 'action_performed', 'notes', 'timestamp'])
                    ->where('id', '>', $cursorId)
                    ->orderBy('id')
                    ->limit($chunkSize)
                    ->lockForUpdate()
                    ->get();

                if ($rows->isEmpty()) {
                    break;
                }

                foreach ($rows as $row) {
                    $id = (int) $row->id;
                    $cursorId = $id;
                    $plainNotes = self::extractPlaintextNotes($row->notes, $id);
                    $timestamp = self::normalizeTimestamp($row->timestamp);

                    $rowHash = self::computeRowHash(
                        $row->user_id !== null ? (int) $row->user_id : null,
                        $row->target_user_id !== null ? (int) $row->target_user_id : null,
                        $row->case_id !== null ? (int) $row->case_id : null,
                        (string) $row->action_performed,
                        $plainNotes,
                        $timestamp,
                        $prevHash,
                    );

                    DB::table('audit_logs')
                        ->where('id', $id)
                        ->update([
                            'prev_hash' => $prevHash,
                            'row_hash' => $rowHash,
                        ]);

                    $prevHash = $rowHash;
                    $lastAuditId = $id;
                }

                if ($rows->count() < $chunkSize) {
                    break;
                }
            }

            DB::table('audit_log_chain_state')
                ->where('id', self::CHAIN_STATE_ID)
                ->update([
                    'last_audit_id' => $lastAuditId,
                    'last_row_hash' => $prevHash,
                ]);
        });
    }

    /**
     * @return array{
     *     valid: bool,
     *     checked: int,
     *     last_audit_id: ?int,
     *     last_row_hash: string,
     *     error: ?string,
     *     broken_id: ?int,
     * }
     */
    public static function verifyChain(int $chunkSize = 500): array
    {
        // Validate key availability up front so empty chains still fail closed if production key is missing.
        self::hmacKey();

        return DB::transaction(function () use ($chunkSize): array {
            // Shared lock coordinates with AuditLog::record() under InnoDB so tip and rows match one snapshot.
            $state = DB::table('audit_log_chain_state')
                ->where('id', self::CHAIN_STATE_ID)
                ->sharedLock()
                ->first();

            if ($state === null) {
                return [
                    'valid' => false,
                    'checked' => 0,
                    'last_audit_id' => null,
                    'last_row_hash' => self::GENESIS_HASH,
                    'error' => 'Missing audit_log_chain_state tip record.',
                    'broken_id' => null,
                ];
            }

            $expectedPrev = self::GENESIS_HASH;
            $lastAuditId = null;
            $checked = 0;
            $cursorId = 0;

            for ($pass = 0; $pass <= self::MAX_VERIFY_CATCHUP_PASSES; $pass++) {
                $sawRows = false;

                while (true) {
                    $rows = DB::table('audit_logs')
                        ->select(['id', 'user_id', 'target_user_id', 'case_id', 'action_performed', 'notes', 'timestamp', 'prev_hash', 'row_hash'])
                        ->where('id', '>', $cursorId)
                        ->orderBy('id')
                        ->limit($chunkSize)
                        ->get();

                    if ($rows->isEmpty()) {
                        break;
                    }

                    $sawRows = true;

                    foreach ($rows as $row) {
                        $id = (int) $row->id;
                        $cursorId = $id;
                        $checked++;

                        $storedPrev = is_string($row->prev_hash) ? $row->prev_hash : '';
                        $storedRow = is_string($row->row_hash) ? $row->row_hash : '';

                        if ($storedPrev === '' || ! hash_equals($expectedPrev, $storedPrev)) {
                            return [
                                'valid' => false,
                                'checked' => $checked,
                                'last_audit_id' => $lastAuditId,
                                'last_row_hash' => $expectedPrev,
                                'error' => "Broken prev_hash link at audit_logs#{$id}.",
                                'broken_id' => $id,
                            ];
                        }

                        try {
                            $plainNotes = self::extractPlaintextNotes($row->notes, $id);
                        } catch (RuntimeException $e) {
                            return [
                                'valid' => false,
                                'checked' => $checked,
                                'last_audit_id' => $lastAuditId,
                                'last_row_hash' => $expectedPrev,
                                'error' => $e->getMessage(),
                                'broken_id' => $id,
                            ];
                        }

                        $expectedRow = self::computeRowHash(
                            $row->user_id !== null ? (int) $row->user_id : null,
                            $row->target_user_id !== null ? (int) $row->target_user_id : null,
                            $row->case_id !== null ? (int) $row->case_id : null,
                            (string) $row->action_performed,
                            $plainNotes,
                            self::normalizeTimestamp($row->timestamp),
                            $expectedPrev,
                        );

                        if ($storedRow === '' || ! hash_equals($expectedRow, $storedRow)) {
                            return [
                                'valid' => false,
                                'checked' => $checked,
                                'last_audit_id' => $lastAuditId,
                                'last_row_hash' => $expectedPrev,
                                'error' => "Row HMAC mismatch at audit_logs#{$id}.",
                                'broken_id' => $id,
                            ];
                        }

                        $expectedPrev = $expectedRow;
                        $lastAuditId = $id;
                    }

                    if ($rows->count() < $chunkSize) {
                        break;
                    }
                }

                $state = DB::table('audit_log_chain_state')
                    ->where('id', self::CHAIN_STATE_ID)
                    ->sharedLock()
                    ->first();

                if ($state === null) {
                    return [
                        'valid' => false,
                        'checked' => $checked,
                        'last_audit_id' => $lastAuditId,
                        'last_row_hash' => $expectedPrev,
                        'error' => 'Missing audit_log_chain_state tip record.',
                        'broken_id' => null,
                    ];
                }

                $stateAuditId = $state->last_audit_id !== null ? (int) $state->last_audit_id : null;
                $stateHash = is_string($state->last_row_hash) ? $state->last_row_hash : '';

                if ($stateAuditId === $lastAuditId && hash_equals($expectedPrev, $stateHash)) {
                    return [
                        'valid' => true,
                        'checked' => $checked,
                        'last_audit_id' => $lastAuditId,
                        'last_row_hash' => $expectedPrev,
                        'error' => null,
                        'broken_id' => null,
                    ];
                }

                // If the tip advanced during a non-locking scan, catch up only when newer rows actually exist.
                if ($stateAuditId === null || ($lastAuditId !== null && $stateAuditId <= $lastAuditId) || (! $sawRows && $pass > 0)) {
                    break;
                }
            }

            return [
                'valid' => false,
                'checked' => $checked,
                'last_audit_id' => $lastAuditId,
                'last_row_hash' => $expectedPrev,
                'error' => 'Audit chain tip mismatch between audit_logs and audit_log_chain_state (possible tail truncation).',
                'broken_id' => $lastAuditId,
            ];
        });
    }

    private static function extractPlaintextNotes(mixed $raw, int $id): ?string
    {
        if ($raw === null) {
            return null;
        }

        $value = (string) $raw;

        if (! ColumnEncryption::looksLikePayload($value)) {
            return $value;
        }

        $decrypted = ColumnEncryption::tryDecrypt($value);

        if ($decrypted === null) {
            throw new RuntimeException("Unable to decrypt audit_logs.notes#{$id} during chain verification.");
        }

        return $decrypted;
    }

    private static function normalizeTimestamp(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        return Carbon::parse((string) $value)->format('Y-m-d H:i:s');
    }

    private static function decodeKeyMaterial(string $rawKey, string $label): string
    {
        if (Str::startsWith($rawKey, 'base64:')) {
            $decoded = base64_decode(substr($rawKey, 7), true);
            if ($decoded === false || $decoded === '') {
                throw new RuntimeException("Configured {$label} is not valid base64.");
            }

            return $decoded;
        }

        return $rawKey;
    }
}

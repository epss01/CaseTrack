<?php

namespace App\Console\Commands;

use App\Support\AuditLogIntegrity;
use Illuminate\Console\Command;
use RuntimeException;

class VerifyAuditChainCommand extends Command
{
    protected $signature = 'casetrack:verify-audit-chain
        {--chunk=500 : Number of audit rows verified per batch}';

    protected $description = 'Verify the tamper-evident HMAC-SHA256 hash chain across audit_logs';

    public function handle(): int
    {
        $rawChunk = (string) $this->option('chunk');

        if (preg_match('/^\d+$/D', $rawChunk) !== 1) {
            $this->error('The --chunk option must be a whole number between 1 and 5000.');

            return self::FAILURE;
        }

        $chunk = (int) $rawChunk;

        if ($chunk < 1 || $chunk > 5000) {
            $this->error('The --chunk option must be a whole number between 1 and 5000.');

            return self::FAILURE;
        }

        try {
            $result = AuditLogIntegrity::verifyChain($chunk);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! $result['valid']) {
            $this->error((string) $result['error']);
            $this->line("Verified {$result['checked']} row(s) before failure.");

            return self::FAILURE;
        }

        $tipId = $result['last_audit_id'] ?? 'none';
        $tipPrefix = substr($result['last_row_hash'], 0, 12);
        $this->info("Audit hash chain valid ({$result['checked']} row(s) verified, tip id: {$tipId}, hash: {$tipPrefix}…).");

        return self::SUCCESS;
    }
}

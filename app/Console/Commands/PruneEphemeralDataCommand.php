<?php

namespace App\Console\Commands;

use App\Services\EphemeralDataPruner;
use Illuminate\Console\Command;

class PruneEphemeralDataCommand extends Command
{
    protected $signature = 'casetrack:prune-ephemeral
        {--receipt-days=30 : Delete completed submission receipts older than this many days}
        {--dry-run : Report eligible counts without deleting rows}';

    protected $description = 'Prune old completed submission receipts and expired database cache entries';

    public function handle(EphemeralDataPruner $pruner): int
    {
        $rawDays = (string) $this->option('receipt-days');

        if (! preg_match('/^\d+$/D', $rawDays)) {
            $this->error('The --receipt-days option must be a whole number between 1 and '.EphemeralDataPruner::MAX_RECEIPT_RETENTION_DAYS.'.');

            return self::FAILURE;
        }

        $days = (int) $rawDays;

        if ($days < 1 || $days > EphemeralDataPruner::MAX_RECEIPT_RETENTION_DAYS) {
            $this->error('The --receipt-days option must be a whole number between 1 and '.EphemeralDataPruner::MAX_RECEIPT_RETENTION_DAYS.'.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = $pruner->prune(receiptRetentionDays: $days, dryRun: $dryRun);
        $verb = $dryRun ? 'Eligible' : 'Pruned';

        $this->line("{$verb} completed submission receipts (>{$days}d): {$result['receipts']}");

        if ($result['cache_skipped']) {
            $this->line('Database cache pruning skipped (active cache driver is not database).');
        } else {
            $this->line("{$verb} expired cache entries: {$result['cache']}");
            $this->line("{$verb} expired cache locks: {$result['cache_locks']}");
        }

        if ($dryRun) {
            $this->info('Dry run complete. No rows were deleted.');
        } else {
            $this->info('Ephemeral data pruning complete.');
        }

        return self::SUCCESS;
    }
}

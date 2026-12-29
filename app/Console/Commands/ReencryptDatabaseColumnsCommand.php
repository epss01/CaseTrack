<?php

namespace App\Console\Commands;

use App\Support\ColumnEncryption;
use Illuminate\Console\Command;
use RuntimeException;

class ReencryptDatabaseColumnsCommand extends Command
{
    protected $signature = 'casetrack:reencrypt
        {--dry-run : Report eligible values without modifying database rows}
        {--force : Re-encrypt values already encrypted under the current APP_KEY}
        {--chunk=200 : Number of rows processed per database transaction chunk}';

    protected $description = 'Re-encrypt encrypted database columns under the current APP_KEY after key rotation';

    public function handle(): int
    {
        if (blank(config('app.key'))) {
            $this->error('APP_KEY must be configured before running casetrack:reencrypt.');

            return self::FAILURE;
        }

        $rawChunk = (string) $this->option('chunk');

        if (preg_match('/^\d+$/D', $rawChunk) !== 1) {
            $this->error('The --chunk option must be a whole number between 1 and 2000.');

            return self::FAILURE;
        }

        $chunk = (int) $rawChunk;

        if ($chunk < 1 || $chunk > 2000) {
            $this->error('The --chunk option must be a whole number between 1 and 2000.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        try {
            $summary = ColumnEncryption::reencryptAll(force: $force, dryRun: $dryRun, chunkSize: $chunk);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $verb = $dryRun ? 'Eligible for re-encryption' : 'Re-encrypted';

        foreach ($summary['tables'] as $table => $stats) {
            $this->line(sprintf(
                '%s: %d rows scanned, %d %s, %d already current, %d null.',
                $table,
                $stats['rows'],
                $stats['reencrypted'],
                strtolower($verb),
                $stats['already_current'],
                $stats['nulls']
            ));
        }

        if ($dryRun) {
            $this->info("Dry run complete ({$summary['total_reencrypted']} value(s) eligible). No rows were modified.");
        } else {
            $this->info("Re-encryption complete ({$summary['total_reencrypted']} value(s) updated across {$summary['total_rows']} row(s)).");
            $this->line('Note: Rotating APP_KEY invalidates existing sessions and pre-rotation submission receipts. Verify reads before removing old keys from APP_PREVIOUS_KEYS.');
        }

        return self::SUCCESS;
    }
}

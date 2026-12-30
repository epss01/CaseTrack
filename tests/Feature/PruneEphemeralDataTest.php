<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CaseModel;
use App\Models\CaseTimeline;
use App\Models\User;
use App\Services\EphemeralDataPruner;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PruneEphemeralDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_prunes_old_completed_receipts_and_keeps_recent_and_in_flight_rows(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        CarbonImmutable::setTestNow($now);

        $oldId = $this->insertReceipt($now->subDays(31));
        $boundaryId = $this->insertReceipt($now->subDays(30));
        $recentId = $this->insertReceipt($now->subDays(29));
        $inFlightId = $this->insertReceipt(null);

        $this->artisan('casetrack:prune-ephemeral')
            ->expectsOutput('Pruned completed submission receipts (>30d): 1')
            ->expectsOutput('Database cache pruning skipped (active cache driver is not database).')
            ->expectsOutput('Ephemeral data pruning complete.')
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseMissing('submission_receipts', ['id' => $oldId]);
        $this->assertDatabaseHas('submission_receipts', ['id' => $boundaryId]);
        $this->assertDatabaseHas('submission_receipts', ['id' => $recentId]);
        $this->assertDatabaseHas('submission_receipts', ['id' => $inFlightId]);
    }

    public function test_prunes_expired_database_cache_and_locks_while_preserving_active_and_forever_entries(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        CarbonImmutable::setTestNow($now);
        config(['cache.default' => 'database']);

        $timestamp = $now->getTimestamp();

        DB::table('cache')->insert([
            ['key' => 'expired-past', 'value' => 'a', 'expiration' => $timestamp - 60],
            ['key' => 'expired-boundary', 'value' => 'b', 'expiration' => $timestamp],
            ['key' => 'active-entry', 'value' => 'c', 'expiration' => $timestamp + 300],
        ]);
        Cache::store('database')->forever('forever-entry', 'persisted');

        DB::table('cache_locks')->insert([
            ['key' => 'lock-past', 'owner' => 'o1', 'expiration' => $timestamp - 10],
            ['key' => 'lock-boundary', 'owner' => 'o2', 'expiration' => $timestamp],
            ['key' => 'lock-active', 'owner' => 'o3', 'expiration' => $timestamp + 120],
        ]);

        $this->artisan('casetrack:prune-ephemeral')
            ->expectsOutput('Pruned completed submission receipts (>30d): 0')
            ->expectsOutput('Pruned expired cache entries: 2')
            ->expectsOutput('Pruned expired cache locks: 2')
            ->expectsOutput('Ephemeral data pruning complete.')
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseMissing('cache', ['key' => 'expired-past']);
        $this->assertDatabaseMissing('cache', ['key' => 'expired-boundary']);
        $this->assertDatabaseHas('cache', ['key' => 'active-entry']);
        $this->assertSame('persisted', Cache::store('database')->get('forever-entry'));

        $this->assertDatabaseMissing('cache_locks', ['key' => 'lock-past']);
        $this->assertDatabaseMissing('cache_locks', ['key' => 'lock-boundary']);
        $this->assertDatabaseHas('cache_locks', ['key' => 'lock-active']);
    }

    public function test_skips_database_cache_tables_when_active_cache_driver_is_not_database(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        CarbonImmutable::setTestNow($now);
        config(['cache.default' => 'array']);

        DB::table('cache')->insert([
            'key' => 'stale-while-array',
            'value' => 'x',
            'expiration' => $now->getTimestamp() - 60,
        ]);
        $oldId = $this->insertReceipt($now->subDays(40));

        $this->artisan('casetrack:prune-ephemeral')
            ->expectsOutput('Pruned completed submission receipts (>30d): 1')
            ->expectsOutput('Database cache pruning skipped (active cache driver is not database).')
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseMissing('submission_receipts', ['id' => $oldId]);
        $this->assertDatabaseHas('cache', ['key' => 'stale-while-array']);
    }

    public function test_dry_run_reports_eligible_counts_without_deleting_rows(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        CarbonImmutable::setTestNow($now);
        config(['cache.default' => 'database']);

        $oldId = $this->insertReceipt($now->subDays(45));
        DB::table('cache')->insert([
            'key' => 'expired-cache',
            'value' => 'v',
            'expiration' => $now->getTimestamp() - 1,
        ]);
        DB::table('cache_locks')->insert([
            'key' => 'expired-lock',
            'owner' => 'o1',
            'expiration' => $now->getTimestamp() - 1,
        ]);

        $this->artisan('casetrack:prune-ephemeral', ['--dry-run' => true])
            ->expectsOutput('Eligible completed submission receipts (>30d): 1')
            ->expectsOutput('Eligible abandoned staged import files (>24h): 0')
            ->expectsOutput('Eligible expired cache entries: 1')
            ->expectsOutput('Eligible expired cache locks: 1')
            ->expectsOutput('Dry run complete. No rows or files were deleted.')
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseHas('submission_receipts', ['id' => $oldId]);
        $this->assertDatabaseHas('cache', ['key' => 'expired-cache']);
        $this->assertDatabaseHas('cache_locks', ['key' => 'expired-lock']);
    }

    public function test_custom_receipt_days_and_invalid_option_handling(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        CarbonImmutable::setTestNow($now);

        $receiptId = $this->insertReceipt($now->subDays(10));

        foreach (['0', '-5', 'abc', '9999', "30\n"] as $invalid) {
            $this->artisan('casetrack:prune-ephemeral', ['--receipt-days' => $invalid])
                ->assertExitCode(Command::FAILURE);
            $this->assertDatabaseHas('submission_receipts', ['id' => $receiptId]);
        }

        $this->artisan('casetrack:prune-ephemeral', ['--receipt-days' => '7'])
            ->expectsOutput('Pruned completed submission receipts (>7d): 1')
            ->assertExitCode(Command::SUCCESS);

        $this->assertDatabaseMissing('submission_receipts', ['id' => $receiptId]);
    }

    public function test_pruner_deletes_across_multiple_chunks_and_never_touches_domain_tables(): void
    {
        $now = CarbonImmutable::parse('2026-12-25 10:00:00');
        config(['cache.default' => 'database']);

        $user = User::factory()->investigator()->create();
        $case = CaseModel::factory()->for($user, 'investigator')->create();
        CaseTimeline::factory()->for($case, 'case')->create();
        AuditLog::record($user, $case, AuditLog::ACTION_CREATE);

        for ($i = 0; $i < 5; $i++) {
            $this->insertReceipt($now->subDays(35 + $i));
            DB::table('cache')->insert([
                'key' => "expired-{$i}",
                'value' => 'v',
                'expiration' => $now->getTimestamp() - 60 - $i,
            ]);
            DB::table('cache_locks')->insert([
                'key' => "lock-{$i}",
                'owner' => 'o',
                'expiration' => $now->getTimestamp() - 60 - $i,
            ]);
        }

        $result = app(EphemeralDataPruner::class)->prune(
            now: $now,
            receiptRetentionDays: 30,
            dryRun: false,
            chunkSize: 2,
        );

        $this->assertSame([
            'receipts' => 5,
            'staged_imports' => 0,
            'cache' => 5,
            'cache_locks' => 5,
            'cache_skipped' => false,
            'dry_run' => false,
        ], $result);

        $this->assertDatabaseCount('submission_receipts', 0);
        $this->assertDatabaseCount('cache', 0);
        $this->assertDatabaseCount('cache_locks', 0);
        $this->assertDatabaseCount('cases', 1);
        $this->assertDatabaseCount('case_timelines', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_command_is_registered_in_the_daily_schedule(): void
    {
        $events = collect(app(Schedule::class)->events());

        $event = $events->first(fn ($scheduled) => str_contains((string) $scheduled->command, 'casetrack:prune-ephemeral'));

        $this->assertNotNull($event, 'Expected casetrack:prune-ephemeral to be registered in the scheduler.');
        $this->assertSame('0 2 * * *', $event->expression);
        $this->assertFalse($event->runsInMaintenanceMode());
        $this->assertTrue($event->withoutOverlapping);
    }

    private function insertReceipt(?CarbonImmutable $completedAt): string
    {
        $id = (string) Str::uuid();

        DB::table('submission_receipts')->insert([
            'id' => $id,
            'actor_hash' => hash('sha256', 'actor'),
            'action' => 'cases.update',
            'target_id' => 1,
            'result_case_id' => null,
            'requires_supervisor' => false,
            'request_hash' => hash('sha256', 'request'),
            'redirect_path' => $completedAt ? '/cases/1' : null,
            'completed_at' => $completedAt?->format('Y-m-d H:i:s'),
        ]);

        return $id;
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OperationalIndexesMigrationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<string, list<string>>> */
    private const EXPECTED_INDEXES = [
        'cases' => [
            'cases_deleted_status_idx' => ['deleted_at', 'status'],
            'cases_investigator_deleted_status_idx' => ['investigator_id', 'deleted_at', 'status'],
        ],
        'case_timelines' => [
            'case_timelines_date_of_docket_idx' => ['date_of_docket'],
            'case_timelines_date_fir_submitted_idx' => ['date_fir_submitted'],
        ],
        'audit_logs' => [
            'audit_logs_action_timestamp_idx' => ['action_performed', 'timestamp'],
        ],
        'submission_receipts' => [
            'submission_receipts_completed_at_idx' => ['completed_at'],
        ],
        'cache' => [
            'cache_expiration_idx' => ['expiration'],
        ],
        'cache_locks' => [
            'cache_locks_expiration_idx' => ['expiration'],
        ],
    ];

    public function test_operational_indexes_exist_and_is_staff_is_removed(): void
    {
        foreach (self::EXPECTED_INDEXES as $table => $expectedIndexes) {
            $existing = $this->indexesByNameFor($table);

            foreach ($expectedIndexes as $name => $columns) {
                $this->assertArrayHasKey($name, $existing, "Expected index {$name} on {$table}.");
                $this->assertSame($columns, $existing[$name], "Expected columns for index {$name} on {$table} to match.");
            }
        }

        $this->assertFalse(Schema::hasColumn('users', 'is_staff'));
    }

    public function test_operational_indexes_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_25_000000_add_operational_indexes.php');

        $migration->down();

        foreach (self::EXPECTED_INDEXES as $table => $expectedIndexes) {
            $existing = $this->indexesByNameFor($table);

            foreach (array_keys($expectedIndexes) as $name) {
                $this->assertArrayNotHasKey($name, $existing, "Expected index {$name} to be dropped from {$table}.");
            }
        }

        $migration->up();

        foreach (self::EXPECTED_INDEXES as $table => $expectedIndexes) {
            $existing = $this->indexesByNameFor($table);

            foreach ($expectedIndexes as $name => $columns) {
                $this->assertArrayHasKey($name, $existing, "Expected index {$name} to be recreated on {$table}.");
                $this->assertSame($columns, $existing[$name], "Expected recreated columns for index {$name} on {$table} to match.");
            }
        }
    }

    public function test_drop_is_staff_migration_rolls_back_and_reapplies_cleanly(): void
    {
        $migration = require database_path('migrations/2026_12_25_000001_drop_is_staff_from_users_table.php');

        $this->assertFalse(Schema::hasColumn('users', 'is_staff'));

        $migration->down();
        $this->assertTrue(Schema::hasColumn('users', 'is_staff'));

        $migration->up();
        $this->assertFalse(Schema::hasColumn('users', 'is_staff'));
    }

    /**
     * @return array<string, list<string>>
     */
    private function indexesByNameFor(string $table): array
    {
        $indexes = [];

        foreach (Schema::getIndexes($table) as $index) {
            $indexes[(string) $index['name']] = array_values(array_map(
                static fn (mixed $column): string => (string) $column,
                $index['columns'],
            ));
        }

        return $indexes;
    }
}

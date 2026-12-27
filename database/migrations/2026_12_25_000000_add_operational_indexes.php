<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->index(['deleted_at', 'status'], 'cases_deleted_status_idx');
            $table->index(['investigator_id', 'deleted_at', 'status'], 'cases_investigator_deleted_status_idx');
        });

        Schema::table('case_timelines', function (Blueprint $table) {
            $table->index('date_of_docket', 'case_timelines_date_of_docket_idx');
            $table->index('date_fir_submitted', 'case_timelines_date_fir_submitted_idx');
        });

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index(['action_performed', 'timestamp'], 'audit_logs_action_timestamp_idx');
        });

        Schema::table('submission_receipts', function (Blueprint $table) {
            $table->index('completed_at', 'submission_receipts_completed_at_idx');
        });

        Schema::table('cache', function (Blueprint $table) {
            $table->index('expiration', 'cache_expiration_idx');
        });

        Schema::table('cache_locks', function (Blueprint $table) {
            $table->index('expiration', 'cache_locks_expiration_idx');
        });
    }

    public function down(): void
    {
        $this->dropIndexIfExists('cache_locks', 'cache_locks_expiration_idx');
        $this->dropIndexIfExists('cache', 'cache_expiration_idx');
        $this->dropIndexIfExists('submission_receipts', 'submission_receipts_completed_at_idx');
        $this->dropIndexIfExists('audit_logs', 'audit_logs_action_timestamp_idx');
        $this->dropIndexIfExists('case_timelines', 'case_timelines_date_fir_submitted_idx');
        $this->dropIndexIfExists('case_timelines', 'case_timelines_date_of_docket_idx');

        // MariaDB/MySQL require an index on investigator_id for its FK before dropping the composite index.
        if (Schema::hasIndex('cases', 'cases_investigator_deleted_status_idx')
            && in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)
            && ! $this->hasAlternativeInvestigatorIndex()) {
            Schema::table('cases', function (Blueprint $table) {
                $table->index('investigator_id', 'cases_investigator_id_foreign');
            });
        }

        $this->dropIndexIfExists('cases', 'cases_investigator_deleted_status_idx');
        $this->dropIndexIfExists('cases', 'cases_deleted_status_idx');
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasIndex($table, $indexName)) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($indexName) {
            $blueprint->dropIndex($indexName);
        });
    }

    private function hasAlternativeInvestigatorIndex(): bool
    {
        foreach (Schema::getIndexes('cases') as $index) {
            if ($index['name'] === 'cases_investigator_deleted_status_idx') {
                continue;
            }

            if (($index['columns'][0] ?? null) === 'investigator_id') {
                return true;
            }
        }

        return false;
    }
};

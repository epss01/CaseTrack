<?php

use App\Support\AuditLogIntegrity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Validate key availability before any DDL so production fails closed without partial schema commits.
        AuditLogIntegrity::hmacKey();

        if (! Schema::hasTable('audit_log_chain_state')) {
            Schema::create('audit_log_chain_state', function (Blueprint $table) {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('last_audit_id')->nullable();
                $table->char('last_row_hash', 64);
            });
        }

        DB::table('audit_log_chain_state')->insertOrIgnore([
            'id' => AuditLogIntegrity::CHAIN_STATE_ID,
            'last_audit_id' => null,
            'last_row_hash' => AuditLogIntegrity::GENESIS_HASH,
        ]);

        $needsPrevHash = ! Schema::hasColumn('audit_logs', 'prev_hash');
        $needsRowHash = ! Schema::hasColumn('audit_logs', 'row_hash');

        if ($needsPrevHash || $needsRowHash) {
            Schema::table('audit_logs', function (Blueprint $table) use ($needsPrevHash, $needsRowHash) {
                if ($needsPrevHash) {
                    $table->char('prev_hash', 64)->nullable()->after('notes');
                }
                if ($needsRowHash) {
                    $table->char('row_hash', 64)->nullable()->after('prev_hash');
                }
            });
        }

        AuditLogIntegrity::backfillExistingRows();
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            if (Schema::hasColumn('audit_logs', 'row_hash')) {
                $table->dropColumn('row_hash');
            }
            if (Schema::hasColumn('audit_logs', 'prev_hash')) {
                $table->dropColumn('prev_hash');
            }
        });

        Schema::dropIfExists('audit_log_chain_state');
    }
};

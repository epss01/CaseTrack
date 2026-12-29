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
        Schema::create('audit_log_chain_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_audit_id')->nullable();
            $table->char('last_row_hash', 64);
        });

        DB::table('audit_log_chain_state')->insert([
            'id' => AuditLogIntegrity::CHAIN_STATE_ID,
            'last_audit_id' => null,
            'last_row_hash' => AuditLogIntegrity::GENESIS_HASH,
        ]);

        Schema::table('audit_logs', function (Blueprint $table) {
            $table->char('prev_hash', 64)->nullable()->after('notes');
            $table->char('row_hash', 64)->nullable()->after('prev_hash');
        });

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

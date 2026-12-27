<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // target_user_id uses nullOnDelete (unlike actor user_id RESTRICT) because target attribution is optional.
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->foreignId('target_user_id')->nullable()->after('user_id')
                ->constrained('users')->nullOnDelete();
            $table->index('timestamp');
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropForeign(['target_user_id']);
            $table->dropColumn('target_user_id');
            $table->dropIndex(['timestamp']);
        });
    }
};

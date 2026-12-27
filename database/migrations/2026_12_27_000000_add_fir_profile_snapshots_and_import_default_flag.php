<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_timelines', function (Blueprint $table) {
            $table->unsignedTinyInteger('fir_snapshot_complexity')->nullable()->after('date_fir_submitted');
            $table->unsignedInteger('fir_snapshot_victims_count')->nullable()->after('fir_snapshot_complexity');
            $table->unsignedInteger('fir_snapshot_respondents_count')->nullable()->after('fir_snapshot_victims_count');
            $table->unsignedInteger('fir_snapshot_complainants_count')->nullable()->after('fir_snapshot_respondents_count');
        });

        Schema::table('cases', function (Blueprint $table) {
            $table->boolean('complexity_defaulted_on_import')->default(false)->after('complexity_weight');
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('complexity_defaulted_on_import');
        });

        Schema::table('case_timelines', function (Blueprint $table) {
            $table->dropColumn([
                'fir_snapshot_complexity',
                'fir_snapshot_victims_count',
                'fir_snapshot_respondents_count',
                'fir_snapshot_complainants_count',
            ]);
        });
    }
};

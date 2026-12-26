<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('case_timelines', function (Blueprint $table) {
            $table->date('date_submission_60th_day_rorp')
                ->nullable()
                ->comment('When the 60th-day RORP was actually submitted')
                ->after('submission_60th_day');
        });
    }

    public function down(): void
    {
        Schema::table('case_timelines', function (Blueprint $table) {
            $table->dropColumn('date_submission_60th_day_rorp');
        });
    }
};

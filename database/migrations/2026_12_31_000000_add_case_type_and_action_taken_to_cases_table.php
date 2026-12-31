<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            if (! Schema::hasColumn('cases', 'case_type')) {
                $table->string('case_type')->nullable()->after('case_title');
            }

            if (! Schema::hasColumn('cases', 'action_taken')) {
                $table->mediumText('action_taken')->nullable()->after('incident_details');
            }
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            if (Schema::hasColumn('cases', 'action_taken')) {
                $table->dropColumn('action_taken');
            }

            if (Schema::hasColumn('cases', 'case_type')) {
                $table->dropColumn('case_type');
            }
        });
    }
};

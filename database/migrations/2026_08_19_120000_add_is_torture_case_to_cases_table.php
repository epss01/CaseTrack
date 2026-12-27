<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Nullable so pre-existing cases remain unclassified rather than silently defaulting to false.
    public function up(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->boolean('is_torture_case')->nullable()->after('complexity_weight');
        });
    }

    public function down(): void
    {
        Schema::table('cases', function (Blueprint $table) {
            $table->dropColumn('is_torture_case');
        });
    }
};

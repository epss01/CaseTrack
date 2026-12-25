<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drops the legacy is_staff flag. Authorization uses roles/role_id exclusively
 * via User::hasRole(), isSupervisor(), isInvestigator(), and isAdmin().
 */
return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('users', 'is_staff')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_staff');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'is_staff')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_staff')->default(false)->after('office_region');
            });
        }
    }
};

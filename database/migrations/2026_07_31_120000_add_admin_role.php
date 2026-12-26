<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->updateOrInsert(
            ['role_name' => Role::ADMIN],
            ['updated_at' => now(), 'created_at' => now()]
        );
    }

    public function down(): void
    {
        DB::table('roles')->where('role_name', Role::ADMIN)->delete();
    }
};

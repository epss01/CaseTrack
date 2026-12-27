<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public const TEST_PASSWORD = 'password123';

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \RuntimeException(
                'Seeding demo accounts is refused outside local/testing (APP_ENV='.app()->environment().').'
            );
        }

        $this->call(RoleSeeder::class);

        $accounts = [
            ['role' => 'admin', 'username' => 'admin', 'first_name' => 'System', 'last_name' => 'Admin'],
            ['role' => 'supervisor', 'username' => 'supervisor', 'first_name' => 'Office', 'last_name' => 'Supervisor'],
            ['role' => 'investigator', 'username' => 'investigator', 'first_name' => 'Field', 'last_name' => 'Investigator'],
        ];

        $credentials = [];

        foreach ($accounts as $account) {
            $existing = User::where('username', $account['username'])->first();

            if ($existing) {
                $existing->update(['password' => self::TEST_PASSWORD]);
            } else {
                User::factory()->{$account['role']}()->create([
                    'username' => $account['username'],
                    'first_name' => $account['first_name'],
                    'last_name' => $account['last_name'],
                    'password' => self::TEST_PASSWORD,
                ]);
            }

            $credentials[] = [$account['username'], self::TEST_PASSWORD];
        }

        $this->command?->table(['username', 'password'], $credentials);
        $this->command?->warn('Local/testing accounts only — do not use this weak password in production.');
    }
}

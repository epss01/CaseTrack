<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class MakeAdminCommand extends Command
{
    protected $signature = 'make:admin';

    protected $description = 'Create an Admin account';

    public function handle(): int
    {
        $username = $this->ask('Username');
        $firstName = $this->ask('First name');
        $lastName = $this->ask('Last name');
        $password = $this->secret('Password (8-72 chars, upper/lowercase, number, symbol)');
        $passwordConfirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'username' => $username,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'username' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => User::passwordRules(),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($username, $firstName, $lastName, $password) {
            $admin = User::create([
                'username' => $username,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'password' => Hash::make($password),
                'role_id' => Role::firstOrCreate(['role_name' => Role::ADMIN])->id,
                'registration_status' => User::REGISTRATION_APPROVED,
                'is_active' => true,
            ]);

            // First admin predates all other accounts, so it is both actor and target.
            AuditLog::record($admin, null, AuditLog::ACTION_ACCOUNT_CREATED, $admin);
        });

        $this->info("Admin account '{$username}' created.");

        return self::SUCCESS;
    }
}

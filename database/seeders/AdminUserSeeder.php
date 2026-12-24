<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the initial administrator account.
 *
 * Safe to run any number of times: the account is looked up by email, so
 * re-running never creates a duplicate, and an existing account's password
 * is left untouched (only its role is guaranteed to be admin).
 *
 *   php artisan db:seed --class=AdminUserSeeder
 */
class AdminUserSeeder extends Seeder
{
    public const EMAIL = 'admin@example.com';

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $admin = User::firstOrNew(['email' => self::EMAIL]);

        if (! $admin->exists) {
            $admin->name = 'Admin';
            $admin->password = Hash::make('Admin@123456');
            $admin->email_verified_at = now();
        }

        $admin->role = UserRole::Admin;
        $admin->save();

        $this->command?->info(
            $admin->wasRecentlyCreated
                ? 'Admin account created: '.self::EMAIL
                : 'Admin account already exists: '.self::EMAIL.' (role ensured, password unchanged)'
        );
    }
}

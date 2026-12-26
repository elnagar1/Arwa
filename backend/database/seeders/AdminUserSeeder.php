<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Create the admin user, or reset its password if it already exists.
     */
    public function run(): void
    {
        $username = config('auth.admin.username');
        $password = config('auth.admin.password');

        // A missing or guessable password must never reach a public server.
        if (app()->isProduction() && strlen((string) $password) < 8) {
            throw new RuntimeException('ADMIN_PASSWORD must be set to at least 8 characters in production.');
        }

        $password = $password ?: 'admin';

        $user = User::firstOrNew(['username' => $username]);
        $user->forceFill([
            'name' => $user->name ?? 'Admin',
            'email' => $user->email ?? "{$username}@localhost",
            'password' => $password,
            'role' => 'admin',
        ])->save();
    }
}

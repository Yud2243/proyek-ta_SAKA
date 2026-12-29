<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        User::firstOrCreate(
            ['email' => 'superadmin@saka.test'],
            [
                'name' => 'Super Admin SAKA',
                'role' => 'super_admin',
                'password' => Hash::make('password123'),
            ]
        );
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_preserves_an_existing_super_admin_password_and_details(): void
    {
        $user = User::factory()->create([
            'email' => 'superadmin@saka.test',
            'name' => 'Nama yang sudah diganti',
            'role' => 'super_admin',
            'password' => Hash::make('kata-sandi-baru'),
        ]);

        $this->seed(DatabaseSeeder::class);

        $user->refresh();
        $this->assertSame('Nama yang sudah diganti', $user->name);
        $this->assertTrue(Hash::check('kata-sandi-baru', $user->password));
        $this->assertSame(1, User::where('email', 'superadmin@saka.test')->count());
    }
}

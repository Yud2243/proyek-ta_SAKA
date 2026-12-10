<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_dashboard(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_super_admin_can_open_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard');
    }

    public function test_admin_cannot_manage_users(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)
            ->get('/users')
            ->assertForbidden();
    }

    public function test_super_admin_can_assign_per_website_permissions_from_the_dashboard(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $website = Website::create([
            'name' => 'Souvenir',
            'slug' => 'souvenir',
            'domain' => 'souvenir.test',
            'api_key' => 'souvenir-key',
            'is_active' => true,
        ]);
        $this->actingAs($superAdmin);

        $this->post(route('users.store'), [
            'name' => 'Admin CMS',
            'email' => 'admin-cms@example.test',
            'role' => 'admin',
            'password' => 'strong-password',
            'password_confirmation' => 'strong-password',
            'website_ids' => [$website->id],
            'permissions' => [$website->id => ['view_website', 'read_catalog']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $admin = User::where('email', 'admin-cms@example.test')->firstOrFail();
        $permissions = json_decode(
            DB::table('admin_website_access')->where('user_id', $admin->id)->value('permissions'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame(['view_website', 'read_catalog'], $permissions);

        $this->get(route('users.edit', $admin))
            ->assertOk()
            ->assertSee('Baca katalog')
            ->assertSee('name="permissions['.$website->id.'][]"', false);

        $this->put(route('users.update', $admin), [
            'name' => 'Admin CMS',
            'email' => 'admin-cms@example.test',
            'role' => 'admin',
            'website_ids' => [$website->id],
            'permissions' => [$website->id => ['view_website']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $permissions = json_decode(
            DB::table('admin_website_access')->where('user_id', $admin->id)->value('permissions'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame(['view_website'], $permissions);
    }
}

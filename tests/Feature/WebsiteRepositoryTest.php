<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_configure_and_check_repository_folders(): void
    {
        $website = $this->website();
        $settings = route('websites.edit', $website).'#github-repository';
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $payload = [
            'owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'preview/content',
            'product_directory' => 'produk', 'article_directory' => 'blog/nested',
        ];

        $this->put(route('websites.repository.update', $website), $payload)
            ->assertSessionHasNoErrors()->assertRedirect($settings);
        $this->assertDatabaseHas('website_repositories', $payload + ['website_id' => $website->id]);
        $this->get(route('websites.edit', $website))->assertOk()
            ->assertSee('Cek akses baca GitHub')->assertSee('souvenir-pernikahan');

        $base = 'https://api.github.com/repos/Yud2243/souvenir-pernikahan/contents/';
        Http::preventStrayRequests();
        Http::fake([
            $base.'produk*' => Http::response([['type' => 'file'], ['type' => 'dir']]),
            $base.'blog/nested*' => Http::response(['message' => 'Not Found'], 404),
        ]);
        $this->post(route('websites.repository.check', $website))
            ->assertRedirect($settings)
            ->assertSessionHas('repository_check.Produk.count', 1)
            ->assertSessionHas('repository_check.Artikel.error', 'Periksa nama repo, cabang, folder, dan izin baca.');
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET'
            && parse_url($request->url(), PHP_URL_PATH) === '/repos/Yud2243/souvenir-pernikahan/contents/blog/nested'
            && str_contains(rawurldecode($request->url()), 'ref=preview/content'));

        $this->put(route('websites.repository.update', $website), array_replace($payload, ['product_directory' => '../produk']))
            ->assertSessionHasErrors('product_directory');
        $this->assertDatabaseHas('website_repositories', $payload + ['website_id' => $website->id]);
    }

    public function test_admin_without_super_admin_role_cannot_change_or_check_repo(): void
    {
        $website = $this->website();
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->websites()->attach($website);
        $this->actingAs($admin);
        Http::fake();

        $this->put(route('websites.repository.update', $website))->assertForbidden();
        $this->post(route('websites.repository.check', $website))->assertForbidden();
        Http::assertNothingSent();
    }

    private function website(): Website
    {
        return Website::create([
            'name' => 'Souvenir Pernikahan', 'slug' => 'souvenir-pernikahan',
            'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'test-key', 'is_active' => true,
        ]);
    }
}

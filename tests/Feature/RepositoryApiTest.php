<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RepositoryApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_grant_and_revoke_per_website_permissions(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $website = $this->website();
        Sanctum::actingAs($superAdmin);

        $this->putJson("/api/v1/websites/{$website->slug}/admins/{$admin->id}/permissions", [
            'permissions' => ['view_website', 'read_catalog'],
        ])->assertOk()->assertJsonPath('data.permissions.1', 'read_catalog');

        $permissions = json_decode(
            DB::table('admin_website_access')->where('user_id', $admin->id)->value('permissions'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        $this->assertSame(['view_website', 'read_catalog'], $permissions);

        Auth::forgetGuards();
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/websites')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/websites/{$website->slug}/products")->assertOk();
        $this->postJson("/api/v1/websites/{$website->slug}/products", [
            'name' => 'Tanpa izin',
            'status' => 'draft',
        ])->assertForbidden();

        Auth::forgetGuards();
        Sanctum::actingAs($superAdmin);
        $this->deleteJson("/api/v1/websites/{$website->slug}/admins/{$admin->id}")->assertOk();
        Auth::forgetGuards();
        Sanctum::actingAs($admin);
        $this->getJson("/api/v1/websites/{$website->slug}/products")->assertNotFound();
    }

    public function test_json_reader_decodes_github_content_and_hides_price_data_without_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $website = $this->website();
        $website->admins()->attach($admin, [
            'permissions' => json_encode(['read_json'], JSON_THROW_ON_ERROR),
        ]);
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
        ]);
        Sanctum::actingAs($admin);
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/saka/catalog/contents/products/catalog.json*' => Http::response([
                'type' => 'file',
                'name' => 'catalog.json',
                'sha' => 'file-sha',
                'content' => base64_encode(json_encode([
                    ['name' => 'Souvenir', 'price' => 50000, 'internal_price' => 20000],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->getJson("/api/v1/websites/{$website->slug}/repository/json?path=products/catalog.json")
            ->assertOk()
            ->assertJsonPath('data.sha', 'file-sha')
            ->assertJsonPath('data.structure', 'array')
            ->assertJsonPath('data.content.0.name', 'Souvenir')
            ->assertJsonMissingPath('data.content.0.price')
            ->assertJsonMissingPath('data.content.0.internal_price')
            ->assertJsonPath('data.raw_json', null);

        $this->getJson("/api/v1/websites/{$website->slug}/repository/json?path=../secrets.json")
            ->assertUnprocessable();
    }

    public function test_super_admin_can_map_custom_json_fields_without_losing_unknown_properties(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $website = $this->website();
        $website->admins()->attach($admin, [
            'permissions' => json_encode(['read_json'], JSON_THROW_ON_ERROR),
        ]);
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
        ]);
        Sanctum::actingAs($superAdmin);

        $this->putJson("/api/v1/websites/{$website->slug}/repository", [
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
            'field_mapping' => ['unknown_field' => 'unsafe.path'],
        ])->assertUnprocessable();

        $this->putJson("/api/v1/websites/{$website->slug}/repository", [
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
            'field_mapping' => [
                'name' => 'display.title',
                'price' => 'display.amount',
                'category' => 'group',
            ],
        ])->assertOk()
            ->assertJsonPath('data.field_mapping.name', 'display.title');

        Auth::forgetGuards();
        Sanctum::actingAs($admin);
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/saka/catalog/contents/products/catalog.json*' => Http::response([
                'type' => 'file',
                'name' => 'catalog.json',
                'sha' => 'mapped-sha',
                'content' => base64_encode(json_encode([
                    'items' => [[
                        'display' => ['title' => 'Mini Box', 'amount' => 75000],
                        'group' => 'Wedding',
                        'unmanaged' => ['source' => 'kept'],
                    ]],
                ], JSON_THROW_ON_ERROR)),
            ]),
        ]);

        $this->getJson("/api/v1/websites/{$website->slug}/repository/json?path=products/catalog.json")
            ->assertOk()
            ->assertJsonPath('data.structure', 'items')
            ->assertJsonPath('data.mapping_required', false)
            ->assertJsonPath('data.mapped_products.0.name', 'Mini Box')
            ->assertJsonPath('data.mapped_products.0.category', 'Wedding')
            ->assertJsonMissingPath('data.mapped_products.0.price')
            ->assertJsonMissingPath('data.content.items.0.display.amount')
            ->assertJsonPath('data.content.items.0.display.title', 'Mini Box')
            ->assertJsonPath('data.content.items.0.unmanaged.source', 'kept')
            ->assertJsonPath('data.raw_json', null);
    }

    public function test_json_publish_requires_latest_sha_and_never_claims_deployment_success(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $website = $this->website();
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
        ]);
        Sanctum::actingAs($superAdmin);
        config(['services.github.token' => 'test-only-token']);
        Http::preventStrayRequests();
        Http::fakeSequence()
            ->push([
                'type' => 'file',
                'name' => 'catalog.json',
                'sha' => 'latest-sha',
                'content' => base64_encode('{"products":[]}'),
            ])
            ->push([
                'content' => ['sha' => 'new-file-sha'],
                'commit' => ['sha' => 'commit-sha'],
            ]);

        $this->putJson("/api/v1/websites/{$website->slug}/repository/json", [
            'path' => 'products/catalog.json',
            'sha' => 'latest-sha',
            'content' => ['products' => [['name' => 'Baru']]],
        ])->assertAccepted()
            ->assertJsonPath('data.commit_sha', 'commit-sha')
            ->assertJsonPath('data.live_status', 'unverified');

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request->hasHeader('Authorization', 'Bearer test-only-token')
            && $request['sha'] === 'latest-sha'
            && $request['branch'] === 'main');

    }

    public function test_stale_json_sha_returns_conflict_without_writing(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $website = $this->website();
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
        ]);
        Sanctum::actingAs($superAdmin);
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/saka/catalog/contents/products/catalog.json*' => Http::response([
                'type' => 'file',
                'name' => 'catalog.json',
                'sha' => 'newer-sha',
                'content' => base64_encode('{"products":[]}'),
            ]),
        ]);

        $this->putJson("/api/v1/websites/{$website->slug}/repository/json", [
            'path' => 'products/catalog.json',
            'sha' => 'stale-sha',
            'content' => ['products' => []],
        ])->assertStatus(409);
        Http::assertSentCount(1);
    }

    public function test_admin_cannot_publish_price_fields_without_price_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $website = $this->website();
        $website->admins()->attach($admin, [
            'permissions' => json_encode(['publish_catalog'], JSON_THROW_ON_ERROR),
        ]);
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
            'field_mapping' => ['price' => 'pricing.amount'],
        ]);
        Sanctum::actingAs($admin);
        Http::preventStrayRequests();

        $this->putJson("/api/v1/websites/{$website->slug}/repository/json", [
            'path' => 'products/catalog.json',
            'content' => ['products' => [['name' => 'Souvenir', 'pricing' => ['amount' => 50000]]]],
        ])->assertForbidden();

        $this->putJson("/api/v1/websites/{$website->slug}/repository/json", [
            'path' => 'products/catalog.json',
            'content' => ['products' => [['name' => 'Souvenir', 'price' => 50000]]],
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_repository_image_upload_uses_configured_directory_and_image_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $website = $this->website();
        $website->admins()->attach($admin, [
            'permissions' => json_encode(['upload_product_image'], JSON_THROW_ON_ERROR),
        ]);
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
            'image_directory' => 'assets',
        ]);
        Sanctum::actingAs($admin);
        config(['services.github.token' => 'test-only-token']);
        Http::preventStrayRequests();
        Http::fake([
            'api.github.com/repos/saka/catalog/contents/assets/products/*' => Http::response([
                'content' => [
                    'sha' => 'image-file-sha',
                    'download_url' => 'https://raw.githubusercontent.com/saka/catalog/main/image.png',
                ],
                'commit' => ['sha' => 'image-commit-sha'],
            ], 201),
        ]);
        $imageBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jMioAAAAASUVORK5CYII=', true);
        $image = UploadedFile::fake()->createWithContent('product.png', $imageBytes);

        $this->post("/api/v1/websites/{$website->slug}/repository/images", [
            'purpose' => 'articles',
            'image' => $image,
        ], ['Accept' => 'application/json'])->assertForbidden();

        $this->post("/api/v1/websites/{$website->slug}/repository/images", [
            'purpose' => 'products',
            'image' => $image,
        ], ['Accept' => 'application/json'])->assertAccepted()
            ->assertJsonPath('data.commit_sha', 'image-commit-sha')
            ->assertJsonPath('data.url', 'https://raw.githubusercontent.com/saka/catalog/main/image.png')
            ->assertJsonPath('data.live_status', 'unverified')
            ->assertDontSee('test-only-token');

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_contains($request->url(), '/contents/assets/products/')
            && $request->hasHeader('Authorization', 'Bearer test-only-token')
            && base64_decode($request['content'], true) === $imageBytes);
        Http::assertSentCount(1);
    }

    public function test_super_admin_publishes_article_markdown_without_claiming_live_deployment(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $website = $this->website();
        $website->repository()->create([
            'owner' => 'saka',
            'repository' => 'catalog',
            'branch' => 'main',
            'product_directory' => 'products',
            'article_directory' => 'articles',
        ]);
        $article = Article::create([
            'title' => "Panduan Saka's",
            'slug' => 'panduan-saka',
            'content' => 'Konten artikel.',
            'status' => 'draft',
        ]);
        $website->articles()->attach($article);
        Sanctum::actingAs($superAdmin);
        config(['services.github.token' => 'test-only-token']);
        Http::preventStrayRequests();
        Http::fakeSequence()
            ->push(['message' => 'Not Found'], 404)
            ->push([
                'content' => ['sha' => 'article-file-sha'],
                'commit' => ['sha' => 'article-commit-sha'],
            ], 201);

        $this->postJson("/api/v1/websites/{$website->slug}/articles/{$article->id}/publish")
            ->assertAccepted()
            ->assertJsonPath('data.commit_sha', 'article-commit-sha')
            ->assertJsonPath('data.live_status', 'unverified')
            ->assertJsonPath('data.article.status', 'published');

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && str_ends_with($request->url(), '/contents/articles/panduan-saka.md')
            && str_contains(base64_decode($request['content']), "title: 'Panduan Saka''s'")
            && str_contains(base64_decode($request['content']), 'Konten artikel.'));
    }

    private function website(): Website
    {
        return Website::create([
            'name' => 'Souvenir',
            'slug' => 'souvenir',
            'domain' => 'souvenir.test',
            'api_key' => 'test-api-key',
            'is_active' => true,
        ]);
    }
}

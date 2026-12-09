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
        ]);
        Sanctum::actingAs($admin);
        Http::preventStrayRequests();

        $this->putJson("/api/v1/websites/{$website->slug}/repository/json", [
            'path' => 'products/catalog.json',
            'content' => ['products' => [['name' => 'Souvenir', 'price' => 50000]]],
        ])->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_mapped_json_edits_preserve_unmapped_content_and_reject_stale_sha(): void
    {
        $website = $this->website();
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $admin = User::factory()->create(['role' => 'admin']);
        $website->admins()->attach($admin, [
            'permissions' => json_encode(['read_json', 'publish_catalog'], JSON_THROW_ON_ERROR),
        ]);
        $url = "/api/v1/websites/{$website->slug}/repository";
        Sanctum::actingAs($superAdmin);
        $this->putJson($url, [
            'owner' => 'saka', 'repository' => 'catalog', 'branch' => 'main',
            'product_directory' => 'products', 'article_directory' => 'articles',
            'catalog_mapping' => [
                'collection' => 'catalog.items',
                'fields' => ['name' => 'title', 'description' => 'details.caption', 'public_price' => 'price'],
            ],
        ])->assertOk()->assertJsonPath('data.catalog_mapping.fields.description', 'details.caption');

        Auth::forgetGuards();
        Sanctum::actingAs($admin);
        config(['services.github.token' => 'test-only-token']);
        $expectedSource = '{"catalog":{"items":[{"title":"Awal","price":20000,"details":{"caption":"Sebelum","flags":{}}},{"title":"Produk lain"}]},"metadata":{"version":2}}';
        Http::preventStrayRequests();
        Http::fake(fn ($request) => $request->method() === 'GET'
            ? Http::response(['type' => 'file', 'sha' => 'original-sha', 'content' => base64_encode($expectedSource)])
            : Http::response(['content' => ['sha' => 'updated-sha'], 'commit' => ['sha' => 'commit-sha']]));

        $this->getJson($url.'/json?path=products/catalog.json')->assertOk()
            ->assertJsonPath('data.mapping_required', false)
            ->assertJsonPath('data.mapped_records.0.fields.name', 'Awal')
            ->assertJsonMissingPath('data.mapped_records.0.fields.public_price');

        $patch = ['path' => 'products/catalog.json', 'sha' => 'original-sha'];
        $this->patchJson($url.'/json/records/0', $patch + ['fields' => ['public_price' => 1]])
            ->assertForbidden();
        $this->patchJson($url.'/json/records/0', array_replace($patch, ['sha' => 'stale', 'fields' => ['name' => 'Ditolak']]))
            ->assertConflict();
        $this->patchJson($url.'/json/records/0', $patch + ['fields' => ['name' => 'Baru', 'description' => 'Sesudah']])
            ->assertAccepted()->assertJsonPath('data.live_status', 'unverified');

        Http::assertSentCount(4);
        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }

            $content = json_decode(base64_decode($request['content'], true), false, 512, JSON_THROW_ON_ERROR);

            return $content->catalog->items[0]->title === 'Baru'
                && $content->catalog->items[0]->price === 20000
                && $content->catalog->items[0]->details->caption === 'Sesudah'
                && $content->catalog->items[0]->details->flags instanceof \stdClass
                && $content->catalog->items[1]->title === 'Produk lain'
                && $content->metadata->version === 2
                && $request['sha'] === 'original-sha';
        });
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
            && str_contains(base64_decode($request['content']), 'title: "Panduan Saka\'s"')
            && str_contains(base64_decode($request['content']), 'Konten artikel.'));
    }

    public function test_repository_images_are_scoped_to_the_configured_directory_and_safe_to_retry(): void
    {
        $website = $this->website();
        $admin = User::factory()->create(['role' => 'admin']);
        $website->admins()->attach($admin, ['permissions' => json_encode(['upload_product_image'], JSON_THROW_ON_ERROR)]);
        $website->repository()->create([
            'owner' => 'saka', 'repository' => 'catalog', 'branch' => 'main',
            'product_directory' => 'products', 'article_directory' => 'articles', 'image_directory' => 'assets/images',
        ]);
        Sanctum::actingAs($admin);
        config(['services.github.token' => 'test-only-token']);

        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jKx8AAAAASUVORK5CYII=', true);
        $path = 'assets/images/products/'.hash('sha256', $bytes).'.png';
        $url = "/api/v1/websites/{$website->slug}/repository/images";
        Http::preventStrayRequests();
        Http::fakeSequence('api.github.com/repos/saka/catalog/contents/'.$path.'*')
            ->pushStatus(404)
            ->push(['content' => ['sha' => 'file-sha'], 'commit' => ['sha' => 'commit-sha']], 201)
            ->push(['type' => 'file', 'sha' => 'file-sha', 'content' => base64_encode($bytes)]);

        $this->post($url, ['type' => 'article', 'image' => UploadedFile::fake()->createWithContent('cover.png', $bytes)], ['Accept' => 'application/json'])
            ->assertForbidden();
        $this->post($url, ['type' => 'product', 'image' => UploadedFile::fake()->createWithContent('cover.png', $bytes)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.path', $path)->assertJsonPath('data.live_status', 'unverified');
        $this->post($url, ['type' => 'product', 'image' => UploadedFile::fake()->createWithContent('renamed.png', $bytes)], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.publication_status', 'already_uploaded');

        Http::assertSentCount(3);
        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && parse_url($request->url(), PHP_URL_PATH) === '/repos/saka/catalog/contents/'.$path
            && base64_decode($request['content'], true) === $bytes);
    }

    public function test_pull_request_preview_requires_confirmation_and_production_requires_matching_deployment(): void
    {
        $website = $this->website();
        $website->repository()->create([
            'owner' => 'saka', 'repository' => 'catalog', 'branch' => 'main',
            'product_directory' => 'products', 'article_directory' => 'articles',
        ]);
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        config(['services.github.token' => 'test-only-token']);
        Http::preventStrayRequests();
        $base = 'https://api.github.com/repos/saka/catalog';
        Http::fake([
            $base.'/contents/products/catalog.json*' => Http::sequence()
                ->pushStatus(404)->pushStatus(404)->pushStatus(404)
                ->push(['content' => ['sha' => 'file-sha'], 'commit' => ['sha' => 'pr-commit']], 201),
            $base.'/git/ref/heads/main*' => Http::response(['object' => ['sha' => 'base-commit']]),
            $base.'/git/refs' => Http::response([], 201),
            $base.'/pulls' => Http::response(['number' => 42], 201),
            $base.'/pulls/42*' => Http::response(['merged' => true, 'merge_commit_sha' => 'merged-commit']),
            $base.'/deployments?*' => Http::response([
                ['id' => 9, 'sha' => 'merged-commit', 'environment' => 'preview'],
                ['id' => 10, 'sha' => 'merged-commit', 'environment' => 'production'],
            ]),
            $base.'/deployments/10/statuses*' => Http::sequence()
                ->push([['state' => 'success', 'environment_url' => 'https://preview.example.test']])
                ->push([['state' => 'success', 'environment_url' => 'https://'.$website->domain]]),
        ]);
        $url = "/api/v1/websites/{$website->slug}/repository";
        $payload = ['path' => 'products/catalog.json', 'content' => ['products' => []], 'mode' => 'pull_request'];
        $preview = $this->putJson($url.'/json', $payload + ['preview' => true])
            ->assertOk()->assertJsonPath('data.publication_status', 'preview')->json('data');
        $this->assertDatabaseCount('content_publications', 0);
        $this->putJson($url.'/json', $payload)->assertConflict();
        $publication = $this->putJson($url.'/json', $payload + ['confirmation' => $preview['confirmation']])
            ->assertAccepted()->assertJsonPath('data.pull_request_number', 42)
            ->assertJsonPath('data.publication_status', 'pull_request_open')->assertJsonPath('data.live_status', 'unverified')->json('data');
        $this->assertStringStartsWith('saka-hub/', $publication['branch']);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/pulls') && $request['base'] === 'main'
            && $request['head'] === $publication['branch']);

        $checkUrl = $url.'/publications/'.$publication['publication_id'].'/check';
        $this->postJson($checkUrl)->assertOk()->assertJsonPath('data.live_status', 'unverified');
        $this->postJson($checkUrl)->assertOk()->assertJsonPath('data.live_status', 'live')
            ->assertJsonPath('data.merge_sha', 'merged-commit');
        $this->getJson($url.'/publications')->assertOk()->assertJsonPath('data.0.live_status', 'live');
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

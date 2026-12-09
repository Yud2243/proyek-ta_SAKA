<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthenticatedCmsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_returns_json_to_clients_without_an_accept_header(): void
    {
        $this->get('/api/v1/auth/me')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->post('/api/v1/auth/login', [])->assertUnprocessable()->assertJsonValidationErrors(['username', 'password']);
    }

    public function test_login_issues_a_bearer_token_and_logout_revokes_it(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => Hash::make('correct-password'),
            'role' => 'admin',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'username' => 'admin@example.test',
            'password' => 'correct-password',
        ])->assertOk()->assertJsonPath('data.user.role', 'admin')
            ->assertJsonMissingPath('data.user.password');

        $token = $response->json('data.access_token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()
            ->assertJsonPath('data.email', $user->email);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_login_rejects_invalid_credentials_without_disclosing_the_account(): void
    {
        User::factory()->create(['email' => 'admin@example.test']);

        $this->postJson('/api/v1/auth/login', [
            'username' => 'admin@example.test',
            'password' => 'wrong-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('username');
    }

    public function test_admin_api_is_limited_to_assigned_websites_and_does_not_expose_prices(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->website('assigned-site');
        $otherSite = $this->website('other-site');
        $this->grant($admin, $site, [
            'view_website', 'read_catalog', 'create_product', 'update_product',
            'delete_product', 'create_article', 'update_article', 'delete_article',
            'import_markdown',
        ]);
        $product = Product::create([
            'name' => 'Produk Rahasia',
            'slug' => 'produk-rahasia',
            'price' => 125000,
            'status' => 'draft',
        ]);
        $site->products()->attach($product);
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/websites')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'assigned-site');
        $this->getJson('/api/v1/websites/other-site/products')->assertNotFound();
        $this->getJson('/api/v1/websites/assigned-site/products')->assertOk()
            ->assertJsonPath('data.0.name', 'Produk Rahasia')
            ->assertJsonMissingPath('data.0.price');
        $this->postJson('/api/v1/websites/assigned-site/products', [
            'name' => 'Produk Baru',
            'category' => 'Souvenir',
            'status' => 'draft',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'produk-baru')
            ->assertJsonMissingPath('data.price');
        $this->postJson('/api/v1/websites/assigned-site/products', [
            'name' => 'Produk Berharga',
            'status' => 'draft',
            'price' => 1000,
        ])->assertUnprocessable()->assertJsonValidationErrors('price');

        $this->assertDatabaseMissing('products', ['slug' => 'produk-berharga']);
        $this->assertNotSame($site->id, $otherSite->id);
    }

    public function test_super_admin_can_manage_priced_products_and_articles(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $site = $this->website('managed-site');
        Sanctum::actingAs($superAdmin);

        $productResponse = $this->postJson('/api/v1/websites/managed-site/products', [
            'name' => 'Produk Tayang',
            'category' => 'Souvenir',
            'price' => 25000,
            'status' => 'published',
        ])->assertCreated()
            ->assertJsonPath('data.price', 25000)
            ->assertJsonPath('data.status', 'published');
        $productId = $productResponse->json('data.id');
        $this->putJson("/api/v1/websites/managed-site/products/{$productId}", [
            'name' => 'Produk Diperbarui',
            'price' => 30000,
            'status' => 'published',
        ])->assertOk()->assertJsonPath('data.price', 30000);
        $this->getJson("/api/v1/websites/managed-site/products/{$productId}")
            ->assertOk()->assertJsonPath('data.name', 'Produk Diperbarui');
        $this->deleteJson("/api/v1/websites/managed-site/products/{$productId}")->assertOk();

        $articleResponse = $this->postJson('/api/v1/websites/managed-site/articles', [
            'title' => 'Artikel Tayang',
            'content' => 'Isi artikel.',
            'status' => 'published',
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'artikel-tayang')
            ->assertJsonPath('data.status', 'published');
        $articleId = $articleResponse->json('data.id');
        $this->putJson("/api/v1/websites/managed-site/articles/{$articleId}", [
            'title' => 'Artikel Diperbarui',
            'content' => 'Isi terbaru.',
            'status' => 'published',
        ])->assertOk()->assertJsonPath('data.slug', 'artikel-diperbarui');
        $this->getJson("/api/v1/websites/managed-site/articles/{$articleId}")
            ->assertOk()->assertJsonPath('data.content', 'Isi terbaru.');
        $this->deleteJson("/api/v1/websites/managed-site/articles/{$articleId}")->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $superAdmin->id,
            'action' => 'update',
        ]);
    }

    public function test_admin_can_bulk_import_markdown_as_drafts_and_duplicate_slugs_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->website('markdown-site');
        $this->grant($admin, $site, [
            'view_website', 'read_catalog', 'create_product', 'update_product',
            'delete_product', 'read_article', 'create_article', 'update_article',
            'delete_article', 'import_markdown',
        ]);
        Sanctum::actingAs($admin);
        $markdown = "---\ntitle: Panduan Saka\nslug: panduan-saka\ncategory: Panduan\n---\n# Isi\nArtikel dari Markdown.";

        $this->postJson('/api/v1/websites/markdown-site/articles/import-markdown', [
            'files' => [UploadedFile::fake()->createWithContent('panduan.md', $markdown)],
        ])->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'panduan-saka')
            ->assertJsonPath('data.0.status', 'draft');

        $this->postJson('/api/v1/websites/markdown-site/articles/import-markdown', [
            'files' => [UploadedFile::fake()->createWithContent('duplicate.md', $markdown)],
        ])->assertUnprocessable();

        $this->assertSame(1, Article::where('slug', 'panduan-saka')->count());
    }

    public function test_admin_edits_cannot_leave_content_published_without_publish_permission(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->website('draft-on-edit-site');
        $this->grant($admin, $site, [
            'read_catalog', 'update_product', 'read_article', 'update_article',
        ]);
        $product = Product::create(['name' => 'Produk', 'slug' => 'produk-live', 'status' => 'published']);
        $article = Article::create(['title' => 'Artikel', 'slug' => 'artikel-live', 'content' => 'Isi', 'status' => 'published']);
        $site->products()->attach($product);
        $site->articles()->attach($article);
        Sanctum::actingAs($admin);

        $this->putJson("/api/v1/websites/{$site->slug}/products/{$product->id}", [
            'name' => 'Produk Diubah',
        ])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->putJson("/api/v1/websites/{$site->slug}/articles/{$article->id}", [
            'title' => 'Artikel Diubah',
        ])->assertOk()->assertJsonPath('data.status', 'draft');
    }

    public function test_edits_require_permissions_for_every_website_sharing_content(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = $this->website('assigned');
        $otherSite = $this->website('other');
        $this->grant($admin, $site, ['update_product', 'update_article', 'publish_article', 'update_price']);

        $product = Product::create(['name' => 'Produk', 'slug' => 'produk', 'public_price' => 25000]);
        $article = Article::create(['title' => 'Artikel', 'slug' => 'artikel', 'content' => 'Isi']);
        $product->websites()->attach([$site->id, $otherSite->id]);
        $article->websites()->attach([$site->id, $otherSite->id]);
        Sanctum::actingAs($admin);

        $productUrl = "/api/v1/websites/{$site->slug}/products/{$product->id}";
        $articleUrl = "/api/v1/websites/{$site->slug}/articles/{$article->id}";
        $this->putJson($productUrl, ['name' => 'Produk Diubah'])->assertForbidden();
        $this->putJson($articleUrl, ['title' => 'Artikel Diubah'])->assertForbidden();
        $this->postJson($articleUrl.'/publish')->assertForbidden();
        $this->assertSame('Produk', $product->fresh()->name);
        $this->assertSame('Artikel', $article->fresh()->title);

        $this->grant($admin, $otherSite, ['update_product', 'update_article']);
        $this->putJson($productUrl, ['public_price' => null])->assertUnprocessable()->assertJsonValidationErrors('public_price');
        $this->assertSame('25000.00', $product->fresh()->public_price);
        $this->putJson($productUrl, ['name' => 'Produk Diubah'])->assertOk()->assertJsonPath('data.name', 'Produk Diubah');
        $this->putJson($articleUrl, ['title' => 'Artikel Diubah'])->assertOk()->assertJsonPath('data.title', 'Artikel Diubah');
    }

    public function test_shared_product_public_price_can_be_overridden_or_hidden_per_website(): void
    {
        $site = $this->website('site-one');
        $otherSite = $this->website('site-two');
        $product = Product::create([
            'name' => 'Produk', 'slug' => 'shared-product', 'price' => 4321,
            'public_price' => 25000, 'public_price_max' => 30000, 'status' => 'published',
        ]);
        $product->websites()->attach([$site->id, $otherSite->id]);
        $admin = User::factory()->create(['role' => 'admin']);
        $this->grant($admin, $site, ['update_price', 'publish_catalog']);
        Sanctum::actingAs($admin);

        $priceUrl = "/api/v1/websites/{$site->slug}/products/{$product->id}/public-price";
        $this->putJson($priceUrl, ['site_price_mode' => 'override', 'site_price' => 22000, 'site_price_max' => 21000])
            ->assertUnprocessable()->assertJsonValidationErrors('site_price_max');
        $this->putJson($priceUrl, ['site_price_mode' => 'override', 'site_price' => 22000])
            ->assertOk()->assertJsonPath('data.price', 22000)->assertJsonPath('data.price_max', null);
        $this->putJson("/api/v1/websites/{$otherSite->slug}/products/{$product->id}/public-price", ['site_price_mode' => 'hidden'])
            ->assertNotFound();

        $this->getJson("/api/v1/sites/{$site->slug}/products", ['X-Site-Key' => $site->api_key])
            ->assertOk()->assertJsonPath('data.0.price', 22000);
        $this->getJson("/api/v1/sites/{$otherSite->slug}/products", ['X-Site-Key' => $otherSite->api_key])
            ->assertOk()->assertJsonPath('data.0.price', 25000);
        $this->putJson($priceUrl, ['site_price_mode' => 'hidden'])
            ->assertOk()->assertJsonPath('data.price', null);
        $this->getJson("/api/v1/sites/{$site->slug}/products", ['X-Site-Key' => $site->api_key])
            ->assertOk()->assertJsonPath('data.0.price', null);
        $this->putJson($priceUrl, ['site_price_mode' => 'inherit'])
            ->assertOk()->assertJsonPath('data.price', 25000)->assertJsonPath('data.price_max', 30000);
        $this->assertSame('4321.00', $product->fresh()->price);
    }

    public function test_article_metadata_rejects_duplicate_schema_and_excludes_editorial_fields_from_public_catalog(): void
    {
        $site = $this->website('seo-catalog');
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $articleUrl = "/api/v1/websites/{$site->slug}/articles";
        $schema = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => 'Tentang katalog'];
        $metadata = [
            'reviewer' => 'Internal reviewer', 'intent' => 'informational', 'keywords' => ['katalog'],
            'tags' => ['souvenir'], 'cover_alt_text' => 'Foto katalog',
            'internal_links' => [['label' => 'Produk', 'url' => '/produk']],
            'faq' => [['question' => 'Apa isi katalog?', 'answer' => 'Pilihan produk.']],
            'json_ld' => $schema,
        ];

        $article = $this->postJson($articleUrl, [
            'title' => 'Tentang katalog', 'content' => 'Isi artikel.', 'status' => 'published',
            'editorial_metadata' => $metadata,
        ])->assertCreated()->assertJsonPath('data.editorial_metadata.reviewer', 'Internal reviewer')->json('data');
        $this->patchJson($articleUrl.'/'.$article['id'], ['editorial_metadata' => ['json_ld' => [$schema, $schema]]])
            ->assertUnprocessable()->assertJsonValidationErrors('editorial_metadata.json_ld');
        $this->patchJson($articleUrl.'/'.$article['id'], ['editorial_metadata' => ['tags' => ['baru']]])
            ->assertOk()->assertJsonPath('data.editorial_metadata.reviewer', 'Internal reviewer');

        $this->getJson("/api/v1/sites/{$site->slug}/articles", ['X-Site-Key' => $site->api_key])
            ->assertOk()->assertJsonPath('data.0.metadata.tags.0', 'baru')
            ->assertJsonPath('data.0.metadata.json_ld.@type', 'Article')
            ->assertJsonMissingPath('data.0.metadata.reviewer')
            ->assertJsonMissingPath('data.0.metadata.intent')
            ->assertJsonMissingPath('data.0.metadata.keywords');
    }

    public function test_activity_api_filters_by_permission_and_neutralizes_csv_formulas(): void
    {
        $allowedSite = $this->website('allowed-activity');
        $otherSite = $this->website('private-activity');
        $admin = User::factory()->create(['name' => '=1+1', 'role' => 'admin']);
        $this->grant($admin, $allowedSite, ['view_own_activity', 'update_product']);
        $this->grant($admin, $otherSite, ['read_catalog']);
        $product = $allowedSite->products()->create(['name' => 'Awal', 'slug' => 'activity-product', 'price' => 976543]);
        ActivityLog::create(['user_id' => $admin->id, 'website_id' => $otherSite->id, 'action' => 'update', 'description' => 'Aktivitas privat']);
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/websites/{$allowedSite->slug}/products/{$product->id}", ['name' => 'Sesudah'])->assertOk();
        $this->getJson('/api/v1/activity?action=update')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.before_values.name', 'Awal')
            ->assertJsonPath('data.0.after_values.name', 'Sesudah')
            ->assertJsonMissingPath('data.0.after_values.price')
            ->assertDontSee('Aktivitas privat');
        $csv = $this->get('/api/v1/activity.csv?action=update')->assertOk()->assertDownload('saka-activity.csv')->streamedContent();
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString('976543', $csv);
        $this->assertStringNotContainsString('Aktivitas privat', $csv);
    }

    private function website(string $slug): Website
    {
        return Website::create([
            'name' => $slug,
            'slug' => $slug,
            'domain' => $slug.'.test',
            'api_key' => 'key-'.$slug,
            'is_active' => true,
        ]);
    }

    private function grant(User $user, Website $website, array $permissions): void
    {
        $user->websites()->attach($website, [
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);
    }
}

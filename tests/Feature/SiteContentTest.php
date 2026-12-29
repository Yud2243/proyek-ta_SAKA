<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_select_an_assigned_site_and_manage_its_articles(): void
    {
        $this->mock(\App\Support\SouvenirContentCreate::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirArticleEdit::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirProductDeletion::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        $site = $this->website('souvenir-pernikahan', 'souvenirpernikahan.web.id');
        $other = $this->website('website-lain', 'lain.test');
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->websites()->attach($site, [
            'permissions' => json_encode([
                'view_website',
                'read_article',
                'create_article',
                'update_article',
                'delete_article',
                'publish_article',
            ], JSON_THROW_ON_ERROR),
        ]);
        $unrelated = $other->articles()->create(['title' => 'Artikel website lain', 'slug' => 'artikel-lain', 'content' => 'Isi']);

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertSee($site->domain)->assertDontSee($other->domain);
        $this->get(route('sites.show', ['site' => $site->slug]))->assertOk()
            ->assertSee('Lihat Website')->assertSee('Kelola Katalog Produk')->assertSee('Kelola Artikel')
            ->assertSee(route('articles.index', ['website' => $site->id]));
        $this->get(route('sites.show', ['site' => $other->slug]))->assertForbidden();
        $this->get(route('articles.create', ['website' => $other->id]))->assertForbidden();

        $params = ['website' => $site->id];
        $index = route('articles.index', $params);
        $this->get($index)->assertOk()->assertDontSee($unrelated->title)->assertSee(route('articles.create', $params));
        $this->get(route('articles.create', $params))->assertOk()->assertSee($site->domain)->assertSee(route('articles.store', $params));

        $data = ['title' => 'Panduan Souvenir', 'content' => 'Isi awal', 'status' => 'published'];
        $this->post(route('articles.store', $params), $data)->assertSessionHasNoErrors()->assertRedirect($index);
        $article = Article::where('slug', 'panduan-souvenir')->firstOrFail();
        $this->assertSame([$site->id], $article->websites->modelKeys());

        $record = ['article' => $article] + $params;
        $this->get($index)->assertOk()->assertSee($article->title)->assertSee(route('articles.edit', $record));
        $this->get(route('articles.edit', $record))->assertOk()->assertSee(route('articles.update', $record));
        $this->put(route('articles.update', $record), array_replace($data, ['content' => 'Isi baru']))
            ->assertSessionHasNoErrors()->assertRedirect($index);
        $api = '/api/v1/sites/souvenir-pernikahan/articles';
        $headers = ['X-Site-Key' => $site->api_key];
        $this->getJson($api, $headers)->assertOk()->assertJsonPath('data.0.content', 'Isi baru');
        $this->delete(route('articles.destroy', $record))->assertRedirect($index);
        $this->getJson($api, $headers)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_scoped_creation_and_edit_keep_product_website_assignments(): void
    {
        $site = $this->website('a', 'a.test');
        $other = $this->website('b', 'b.test');
        $admin = User::factory()->create(['role' => 'admin']);
        $admin->websites()->attach($site, [
            'permissions' => json_encode(['read_catalog', 'create_product', 'update_product', 'update_price'], JSON_THROW_ON_ERROR),
        ]);
        $admin->websites()->attach($other, [
            'permissions' => json_encode(['read_catalog', 'create_product', 'update_product', 'update_price'], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($admin);

        $params = ['website' => $site->id];
        $index = route('products.index', $params);
        $this->get($index)->assertOk()->assertSee(route('products.create', $params));
        $this->get(route('products.create', $params))->assertOk()->assertSee(route('products.store', $params));
        $data = ['name' => 'Tote bag', 'price' => 10000, 'status' => 'draft'];
        $this->post(route('products.store', $params), $data)->assertSessionHasNoErrors()->assertRedirect($index);
        $product = Product::where('slug', 'tote-bag')->firstOrFail();
        $this->assertSame([$site->id], $product->websites->modelKeys());
        $product->update(['cover_image' => 'products/tote-bag.jpg']);
        $this->get($index)->assertOk()
            ->assertSeeInOrder([
                'class="ui-catalog-gallery"',
                'class="ui-catalog-card-cover"',
                'data-animated-content-photo',
                asset('storage/products/tote-bag.jpg'),
                '>Tote bag</h2>',
                route('products.edit', ['product' => $product] + $params),
            ], false);

        $product->websites()->attach($other);
        $this->put(route('products.update', ['product' => $product] + $params), $data)->assertSessionHasNoErrors()->assertRedirect($index);
        $this->assertEqualsCanonicalizing([$site->id, $other->id], $product->fresh()->websites->modelKeys());
    }

    public function test_local_preview_reflects_dashboard_saves_and_enforces_site_access(): void
    {
        $this->mock(\App\Support\SouvenirContentCreate::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirProductEdit::class, fn ($mock) => $mock->shouldReceive('publish')->twice()->andReturn('mock-commit'));
        config(['app.env' => 'local']);
        $site = $this->website('souvenir-pernikahan', 'souvenirpernikahan.web.id');
        $other = $this->website('website-lain', 'lain.test');
        $admin = User::factory()->create(['role' => 'admin']);
        $site->admins()->attach($admin, [
            'permissions' => json_encode([
                'view_website',
                'read_catalog',
                'create_product',
                'update_product',
                'update_price',
                'publish_catalog',
            ], JSON_THROW_ON_ERROR),
        ]);
        $other->products()->create(['name' => 'Produk website lain', 'slug' => 'produk-lain', 'price' => 10000, 'status' => 'published']);
        $base = ['site' => $site->slug, 'type' => 'produk'];
        $detail = route('sites.preview', $base + ['slug' => 'souvenir-uji']);
        $this->get(route('sites.preview', $base))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get(route('sites.preview', $base))->assertForbidden();

        $this->actingAs($admin);
        $siteParams = ['website' => $site->id];
        $product = [
            'name' => 'Souvenir Uji',
            'description' => 'Deskripsi awal',
            'price' => 12500,
            'public_price' => 12500,
            'status' => 'published',
        ];
        $this->post(route('products.store', $siteParams), $product)->assertRedirect(route('products.index', $siteParams));
        $this->get(route('products.index', $siteParams))->assertOk()->assertSee($detail);
        $this->get(route('sites.preview', $base))->assertOk()->assertSee('Souvenir Uji')->assertDontSee('Produk website lain');
        $this->get($detail)->assertOk()->assertSee('Deskripsi awal')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $record = Product::where('slug', 'souvenir-uji')->firstOrFail();
        $update = route('products.update', ['product' => $record] + $siteParams);
        $this->put($update, array_replace($product, ['description' => 'Deskripsi baru']))->assertRedirect(route('products.index', $siteParams));
        $this->get($detail)->assertOk()->assertSee('Deskripsi baru')->assertDontSee('Deskripsi awal');
        $this->put($update, array_replace($product, ['status' => 'draft']))->assertRedirect(route('products.index', $siteParams));
        $this->get($detail)->assertNotFound();

        $site->articles()->create(['title' => 'Sudah terbit', 'slug' => 'sudah-terbit', 'content' => 'Isi artikel', 'status' => 'published']);
        $site->articles()->create(['title' => 'Belum tayang', 'slug' => 'belum-tayang', 'content' => 'Isi lain', 'status' => 'published', 'published_at' => now()->addDay()]);
        $this->get(route('sites.preview', ['site' => $site->slug, 'type' => 'artikel']))->assertOk()->assertSee('Sudah terbit')->assertDontSee('Belum tayang');

        config(['app.env' => 'production']);
        $this->get(route('sites.preview', $base))->assertNotFound();
    }

    public function test_dashboard_product_routes_enforce_website_permissions(): void
    {
        $site = $this->website('read-only', 'read-only.test');
        $admin = User::factory()->create(['role' => 'admin']);
        $site->admins()->attach($admin, [
            'permissions' => json_encode(['read_catalog'], JSON_THROW_ON_ERROR),
        ]);
        $product = $site->products()->create([
            'name' => 'Produk hanya baca',
            'slug' => 'produk-hanya-baca',
            'price' => 99999,
            'public_price' => 12999,
            'status' => 'draft',
        ]);
        $this->actingAs($admin);

        $this->get(route('products.index', ['website' => $site->id]))
            ->assertOk()
            ->assertSee($product->name)
            ->assertSee('Rp12.999')
            ->assertDontSee('Rp99.999')
            ->assertDontSee(route('products.edit', ['product' => $product, 'website' => $site->id]));
        $this->get(route('products.create', ['website' => $site->id]))->assertForbidden();
        $this->get(route('products.edit', ['product' => $product, 'website' => $site->id]))->assertForbidden();
        $this->delete(route('products.destroy', ['product' => $product, 'website' => $site->id]))->assertForbidden();
        $this->post(route('products.store', ['website' => $site->id]), [
            'name' => 'Unauthorized',
            'status' => 'draft',
        ])->assertForbidden();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => $product->name]);
    }

    private function website(string $slug, string $domain): Website
    {
        return Website::create(['name' => $slug, 'slug' => $slug, 'domain' => $domain, 'is_active' => true, 'api_key' => 'key-'.$slug]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Product;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    private function website(string $slug, bool $active = true): Website
    {
        return Website::create([
            'name' => $slug,
            'slug' => $slug,
            'domain' => $slug.'.test',
            'api_key' => 'secret-'.$slug,
            'is_active' => $active,
        ]);
    }

    public function test_catalog_requires_correct_key_and_an_active_website(): void
    {
        $site = $this->website('site-a');
        $inactive = $this->website('inactive', false);

        $this->getJson('/api/v1/sites/site-a/products')->assertUnauthorized();
        $this->withHeader('X-Site-Key', 'wrong')->getJson('/api/v1/sites/site-a/articles')->assertUnauthorized();
        $this->withHeader('X-Site-Key', $inactive->api_key)->getJson('/api/v1/sites/inactive/products')->assertNotFound();
        $this->withHeader('X-Site-Key', $site->api_key)->getJson('/api/v1/sites/unknown/products')->assertNotFound();
    }

    public function test_allowed_browser_origin_still_requires_a_valid_api_key(): void
    {
        $site = $this->website('site-a');
        $origin = 'https://hamperslebaran.biz.id';

        $this->getJson('/api/v1/sites/site-a/products', ['Origin' => $origin])
            ->assertUnauthorized()->assertHeader('Access-Control-Allow-Origin', $origin);
        $this->getJson('/api/v1/sites/site-a/products', ['Origin' => $origin, 'X-Site-Key' => $site->api_key])
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', $origin);
        $this->getJson('/api/v1/sites/site-a/products', ['Origin' => 'https://example.org', 'X-Site-Key' => $site->api_key])
            ->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_each_website_has_its_own_limit_even_when_sharing_an_ip(): void
    {
        $site = $this->website('site-a');
        $other = $this->website('site-b');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => $site->api_key])->assertOk();
        }

        $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => $site->api_key])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->getJson('/api/v1/sites/site-b/products', ['X-Site-Key' => $other->api_key])
            ->assertOk();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11']);
        $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => $site->api_key])->assertStatus(429);
    }

    public function test_ip_limit_also_applies_to_invalid_api_keys(): void
    {
        $this->website('site-a');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20']);

        for ($i = 0; $i < 600; $i++) {
            $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => 'wrong'])->assertUnauthorized();
        }

        $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => 'wrong'])
            ->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_invalid_keys_do_not_consume_a_websites_verified_quota(): void
    {
        $site = $this->website('site-a');
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.30']);

        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => 'wrong'])->assertUnauthorized();
        }
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/sites/site-a/articles', ['X-Site-Key' => $site->api_key])->assertOk();
        }
        $this->getJson('/api/v1/sites/site-a/products', ['X-Site-Key' => $site->api_key])->assertStatus(429);
    }

    public function test_products_are_published_and_scoped_to_the_requested_website(): void
    {
        $site = $this->website('site-a');
        $other = $this->website('site-b');
        $published = Product::create(['name' => 'Produk A', 'slug' => 'produk-a', 'price' => 100, 'status' => 'published']);
        $draft = Product::create(['name' => 'Draft', 'slug' => 'draft', 'price' => 200, 'status' => 'draft']);
        $otherProduct = Product::create(['name' => 'Produk B', 'slug' => 'produk-b', 'price' => 300, 'status' => 'published']);
        $site->products()->attach([$published->id, $draft->id]);
        $other->products()->attach($otherProduct);

        $this->withHeader('X-Site-Key', $site->api_key)->getJson('/api/v1/sites/site-a/products')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'produk-a')
            ->assertJsonMissing(['name' => 'Draft'])->assertJsonMissing(['name' => 'Produk B']);
    }

    public function test_articles_exclude_drafts_future_publications_and_other_websites(): void
    {
        $site = $this->website('site-a');
        $other = $this->website('site-b');
        $published = Article::create(['title' => 'Terbit', 'slug' => 'terbit', 'content' => 'Isi', 'status' => 'published', 'published_at' => now()->subDay()]);
        $future = Article::create(['title' => 'Terjadwal', 'slug' => 'terjadwal', 'content' => 'Isi', 'status' => 'published', 'published_at' => now()->addDay()]);
        $draft = Article::create(['title' => 'Draft', 'slug' => 'draft', 'content' => 'Isi', 'status' => 'draft']);
        $otherArticle = Article::create(['title' => 'Lain', 'slug' => 'lain', 'content' => 'Isi', 'status' => 'published', 'published_at' => now()->subDay()]);
        $site->articles()->attach([$published->id, $future->id, $draft->id]);
        $other->articles()->attach($otherArticle);

        $this->withHeader('X-Site-Key', $site->api_key)->getJson('/api/v1/sites/site-a/articles')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.slug', 'terbit')
            ->assertJsonMissing(['title' => 'Terjadwal'])->assertJsonMissing(['title' => 'Lain']);
    }
}

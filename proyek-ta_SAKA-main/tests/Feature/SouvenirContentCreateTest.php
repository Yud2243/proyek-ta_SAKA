<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SouvenirContentCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_product_sends_only_public_fields_and_records_source_url(): void
    {
        $site = $this->fixture();
        $this->fakeGithub();
        $this->post(route('products.store'), ['name' => 'Produk Baru', 'price' => 12345, 'public_price' => 99000, 'description' => 'Deskripsi', 'status' => 'published', 'website_ids' => [$site->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'belum diverifikasi'));
        $this->assertDatabaseHas('products', ['slug' => 'produk-baru', 'source_url' => 'https://souvenirpernikahan.web.id/produk/produk-baru']);
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT' || ! str_contains($request->url(), 'saka-created-content.json')) return false;
            $data = json_decode(base64_decode($request['content']), true)['products']['produk-baru'];
            return $data['public_price'] === 99000 && ! array_key_exists('price', $data) && ! str_contains(json_encode($data), '12345');
        });
    }

    public function test_published_article_is_sent_and_draft_never_contacts_github(): void
    {
        $site = $this->fixture();
        $this->fakeGithub();
        $this->post(route('articles.store'), ['title' => 'Artikel Baru', 'content' => 'Isi', 'status' => 'published', 'website_ids' => [$site->id]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('articles', ['slug' => 'artikel-baru', 'source_url' => 'https://souvenirpernikahan.web.id/blog/artikel-baru']);
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_contains(base64_decode($request['content']), 'Artikel Baru'));
        Http::fake();
        $this->post(route('articles.store'), ['title' => 'Draft', 'content' => 'Isi', 'status' => 'draft', 'website_ids' => [$site->id]])->assertSessionHasNoErrors();
        Http::assertNothingSent();
    }

    public function test_missing_setup_does_not_create_published_product(): void
    {
        $site = $this->fixture();
        Http::preventStrayRequests();
        Http::fake(['api.github.com/*' => Http::response([], 404)]);
        $this->from('/products/create')->post(route('products.store'), ['name' => 'Tidak Tersimpan', 'price' => 1, 'status' => 'published', 'website_ids' => [$site->id]])->assertSessionHasErrors('online_create');
        $this->assertDatabaseMissing('products', ['slug' => 'tidak-tersimpan']);
    }

    public function test_static_hampers_site_can_create_edit_and_delete_a_managed_product(): void
    {
        config(['services.github.site_tokens' => ['hamperslebaran.biz.id' => 'hampers-test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Hampers', 'slug' => 'hampers', 'domain' => 'hamperslebaran.biz.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'laudyaregina32-art', 'repository' => 'hampers-lebaran', 'branch' => 'main', 'product_directory' => 'paket', 'article_directory' => 'blog']);
        $manifest = '{"version":1,"products":{},"articles":{}}';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$manifest) {
            $this->assertStringContainsString('/laudyaregina32-art/hampers-lebaran/', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer hampers-test-token'));
            if (str_contains($request->url(), '/contents/paket/')) {
                return Http::response([], 404);
            }
            if ($request->method() === 'PUT') {
                $manifest = base64_decode($request['content']);
                return Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'new-sha']]);
            }
            $content = str_contains($request->url(), 'saka-created-content.json') ? $manifest : 'build';

            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });

        $form = ['name' => 'Produk Uji', 'price' => 12345, 'status' => 'published', 'website_ids' => [$site->id]];
        $this->post(route('products.store'), $form)->assertSessionHasNoErrors();
        $product = Product::where('slug', 'produk-uji')->firstOrFail();
        $this->assertSame('https://hamperslebaran.biz.id/paket/produk-uji', $product->source_url);
        $form['name'] = 'Produk diperbarui';
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors();
        $published = json_decode($manifest, true)['products']['produk-uji'];
        $this->assertSame('Produk diperbarui', $published['name']);
        $this->assertArrayNotHasKey('price', $published);
        $this->delete(route('products.destroy', $product))->assertSessionHasNoErrors();
        $this->assertSame([], json_decode($manifest, true)['products']);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    private function fixture(): Website
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        return $site;
    }

    private function fakeGithub(): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $url = $request->url();
            if ($request->method() === 'PUT') return Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'new-sha']]);
            if (str_contains($url, '/produk/') || str_contains($url, '/blog/')) return Http::response([], 404);
            $content = str_contains($url, 'saka-created-content.json') ? '{"version":1,"products":{},"articles":{}}'
                : (str_contains($url, 'saka-deleted-') ? '{"version":1,"slugs":[]}' : 'sample');
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });
    }
}

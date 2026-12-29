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

    public function test_imported_hampers_edits_the_native_price_and_requires_deployed_deletion_support(): void
    {
        config(['services.github.site_tokens' => ['hamperslebaran.biz.id' => 'hampers-test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Hampers', 'slug' => 'hampers', 'domain' => 'hamperslebaran.biz.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'laudyaregina32-art', 'repository' => 'hampers-lebaran', 'branch' => 'main', 'product_directory' => 'paket', 'article_directory' => 'blog']);
        $product = Product::create(['name' => 'Hampers Custom', 'slug' => 'hampers-custom', 'price' => 1,
            'public_price' => 550000, 'status' => 'published', 'source_url' => 'https://hamperslebaran.biz.id/paket/hampers-custom']);
        $product->websites()->attach($site);
        $page = '<main><h1>Hampers Custom</h1><p data-saka-product-price="">Rp 550.000</p><p class="hl-product-price">Mulai Rp 300.000</p></main>';
        $manifest = '{"version":1,"products":{},"articles":{}}';
        $builder = '';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$page, &$manifest, &$builder) {
            $path = explode('/contents/', parse_url($request->url(), PHP_URL_PATH), 2)[1];
            if ($request->method() === 'PUT') {
                $this->assertSame('existing-file', $request['sha']);
                $this->assertContains($path, ['paket/hampers-custom.html', 'saka-created-content.json']);
                if ($path === 'paket/hampers-custom.html') $page = base64_decode($request['content']);
                else $manifest = base64_decode($request['content']);

                return Http::response(['commit' => ['sha' => 'commit']]);
            }
            $body = match ($path) {
                'paket/hampers-custom.html' => $page,
                'saka-created-content.json' => $manifest,
                'scripts/saka-static-content.cjs' => $builder,
                'vercel.json' => '{"buildCommand":"node scripts/saka-static-content.cjs","outputDirectory":"saka-dist"}',
            };

            return Http::response(['type' => 'file', 'sha' => 'existing-file', 'content' => base64_encode($body)]);
        });

        $this->put(route('products.update', $product), ['name' => $product->name, 'price' => 1, 'public_price' => 550000,
            'status' => 'published', 'website_ids' => [$site->id]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('class="hl-product-price">Mulai Rp 550.000', $page);
        $this->assertStringNotContainsString('data-saka-product-price', $page);

        $this->delete(route('products.destroy', $product))->assertSessionHasErrors('delete');
        $this->assertModelExists($product);
        $builder = 'const removed = manifest.deletedProducts ?? [];';
        $this->delete(route('products.destroy', $product))->assertSessionHasNoErrors();
        $this->assertSame(['hampers-custom'], json_decode($manifest, true)['deletedProducts']);
        $this->assertModelMissing($product);
    }

    public function test_editing_an_imported_goodie_bag_article_sends_the_changed_fields_to_github(): void
    {
        config(['services.github.site_tokens' => ['goodiebag.web.id' => 'goodiebag-test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Goodie Bag', 'slug' => 'goodie-bag', 'domain' => 'goodiebag.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $article = $site->articles()->create([
            'title' => 'Judul lama', 'slug' => 'goodiebag-artikel-lama', 'content' => 'Isi impor', 'status' => 'published',
            'source_url' => 'https://www.goodiebag.web.id/blog/artikel-lama.html',
        ]);

        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            $this->assertStringContainsString('/Devaliana04/goodebag-custom/', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer goodiebag-test-token'));
            if ($request->method() === 'PUT') {
                $this->assertStringContainsString('/contents/saka-created-content.json', $request->url());
                $this->assertSame('old-sha', $request['sha']);
                $manifest = json_decode(base64_decode($request['content']), true);
                $this->assertSame(['artikel-lama' => ['title' => 'Judul baru']], $manifest['articleEdits']);
                $this->assertSame([], $manifest['articles']);
                return Http::response(['commit' => ['sha' => 'commit']]);
            }
            $content = str_contains($request->url(), 'saka-created-content.json')
                ? '{"version":1,"products":{},"articles":{}}' : 'existing source';
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });

        $this->put(route('articles.update', $article), [
            'title' => 'Judul baru', 'content' => 'Isi impor', 'status' => 'published', 'website_ids' => [$site->id],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'dikirim ke GitHub'));
        $this->assertSame('Judul baru', $article->refresh()->title);
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT');
    }

    public function test_lebaran_article_edits_and_removals_reach_the_original_repo(): void
    {
        config(['services.github.site_tokens' => ['souvenirlebaran.web.id' => 'lebaran-test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Lebaran', 'slug' => 'lebaran', 'domain' => 'souvenirlebaran.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'samidgtg101', 'repository' => 'website-lebaran', 'branch' => 'main', 'product_directory' => 'paket', 'article_directory' => 'blog']);
        $article = $site->articles()->create([
            'slug' => 'artikel-untuk-lebaran', 'title' => 'Judul lama', 'content' => 'Isi asli.',
            'status' => 'published', 'source_url' => 'https://souvenirlebaran.web.id/blog/artikel-untuk-lebaran',
        ]);
        $manifest = '{"version":1,"products":{},"articles":{}}';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$manifest) {
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer lebaran-test-token'));
            $path = explode('/contents/', parse_url($request->url(), PHP_URL_PATH), 2)[1];
            if ($request->method() === 'PUT') {
                $this->assertSame('saka-created-content.json', $path);
                $this->assertSame('existing-file', $request['sha']);
                $manifest = base64_decode($request['content']);

                return Http::response(['commit' => ['sha' => 'commit']]);
            }
            $content = match ($path) {
                'saka-created-content.json' => $manifest,
                'scripts/saka-static-content.cjs' => 'const deleted = manifest.deletedArticles;',
                'scripts/saka-legacy-article.cjs' => 'function editArticle() {}',
                'blog/artikel-untuk-lebaran.html' => '<main><h1>Judul lama</h1><article class="lb-article-body"><p>Isi asli.</p></article></main>',
                'vercel.json' => '{"buildCommand":"node scripts/saka-static-content.cjs","outputDirectory":"saka-dist"}',
            };

            return Http::response(['type' => 'file', 'sha' => 'existing-file', 'content' => base64_encode($content)]);
        });

        $this->put(route('articles.update', $article), [
            'title' => 'Judul baru di website', 'content' => 'Isi asli.', 'status' => 'published', 'website_ids' => [$site->id],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'dikirim ke GitHub'));
        $edit = json_decode($manifest, true)['articleEdits'][$article->slug];
        $this->assertSame(['title' => 'Judul baru di website'], $edit);

        $this->delete(route('articles.destroy', $article))->assertSessionHasNoErrors();
        $data = json_decode($manifest, true);
        $this->assertSame([$article->slug], $data['deletedArticles']);
        $this->assertArrayNotHasKey($article->slug, $data['articleEdits']);
        $this->assertModelMissing($article);
    }

    public function test_imported_product_sends_saved_public_price_to_its_original_page(): void
    {
        config(['services.github.site_tokens' => ['goodiebag.web.id' => 'goodiebag-test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Goodie Bag', 'slug' => 'goodie-bag', 'domain' => 'goodiebag.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $product = $site->products()->create([
            'name' => 'Nama impor', 'slug' => 'goodiebag-event-promosi', 'description' => 'Ringkasan impor', 'price' => 12345,
            'public_price' => 60000, 'status' => 'published', 'source_url' => 'https://www.goodiebag.web.id/produk/event-promosi.html',
        ]);
        $original = '<html><head><script type="application/ld+json">{"@type":"Product","offers":{"@type":"AggregateOffer","lowPrice":"4500","highPrice":"25000"}}</script></head>'
            .'<body><nav>Navigasi lama</nav><main><h1>Nama impor</h1><p>Detail produk asli</p></main></body></html>';
        $page = $original;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$page) {
            if (str_contains($request->url(), '/contents/saka-created-content.json')) {
                return Http::response(['type' => 'file', 'sha' => 'manifest-sha', 'content' => base64_encode('{"version":1,"products":{},"articles":{}}')]);
            }
            $this->assertStringContainsString('/Devaliana04/goodebag-custom/contents/produk/event-promosi.html', $request->url());
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer goodiebag-test-token'));
            if ($request->method() === 'PUT') {
                $this->assertSame('original-sha', $request['sha']);
                $this->assertSame('main', $request['branch']);
                $page = base64_decode($request['content']);

                return Http::response(['commit' => ['sha' => 'commit']]);
            }

            return Http::response(['type' => 'file', 'sha' => 'original-sha', 'content' => base64_encode($page)]);
        });

        $form = [
            'name' => 'Nama impor', 'description' => 'Ringkasan impor', 'price' => 12345,
            'public_price' => 60000, 'status' => 'published', 'website_ids' => [$site->id],
        ];
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'dikirim ke GitHub'));
        $this->assertStringContainsString('Rp 60.000', $page);
        $this->assertStringContainsString('"price": 60000', $page);
        $this->assertStringContainsString('<nav>Navigasi lama</nav>', $page);
        $this->assertStringContainsString('<p>Detail produk asli</p>', $page);
        $this->assertStringNotContainsString('12345', $page);
        $this->assertSame('60000.00', $product->refresh()->public_price);

        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Produk tersimpan. Data publik sudah sesuai dengan versi di GitHub.');
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'PUT'));

        $this->get(route('products.edit', $product))->assertOk()
            ->assertSeeInOrder(['id="public_price"', 'Harga internal SAKA', 'id="price"'], false);
        $form['public_price'] = 65000;
        $this->put(route('products.update', $product), $form)->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'dikirim ke GitHub'));

        $this->assertStringContainsString('Rp 65.000', $page);
        $this->assertStringNotContainsString('Rp 60.000', $page);
        $this->assertSame('65000.00', $product->refresh()->public_price);
        $this->assertCount(2, Http::recorded(fn (Request $request) => $request->method() === 'PUT'));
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

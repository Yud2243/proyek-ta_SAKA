<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteArticleSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_refreshes_the_date_of_an_existing_public_article_without_reimporting_it(): void
    {
        $site = Website::create([
            'name' => 'Goodie Bag', 'slug' => 'goodie-bag', 'domain' => 'goodiebag.web.id',
            'api_key' => 'test', 'is_active' => true,
        ]);
        $site->forceFill(['article_sync_slugs' => ['artikel-lama']])->save();
        $origin = 'https://'.$site->domain;
        $url = $origin.'/blog/artikel-lama';
        $article = $site->articles()->create([
            'title' => 'Judul di SAKA', 'slug' => 'artikel-lama', 'content' => 'Isi di SAKA.',
            'status' => 'published', 'published_at' => '2026-12-22 17:00:00',
            'source_url' => $url, 'cover_image' => 'articles/sampul.webp',
        ]);
        $published = '2026-12-24';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($origin, $url, &$published) {
            return match ($request->url()) {
                $origin.'/sitemap.xml' => Http::response('<urlset><url><loc>'.$url.'</loc></url></urlset>'),
                $origin.'/blog' => Http::response('<main></main>', 200, ['Content-Type' => 'text/html']),
                $url => Http::response(
                    '<link rel="canonical" href="'.$url.'"><script type="application/ld+json">'
                    .json_encode(['datePublished' => $published]).'</script>'
                    .'<main><article><h1>Judul di website</h1><p>Isi di website.</p></article></main>',
                    200,
                    ['Content-Type' => 'text/html']
                ),
            };
        });

        $this->artisan('saka:sync-articles')
            ->expectsOutput('goodiebag.web.id memperbarui tanggal 1 artikel.')
            ->assertSuccessful();
        $article->refresh();
        $this->assertSame('2026-12-24', $article->published_at->copy()->setTimezone('Asia/Jakarta')->toDateString());
        $this->assertSame('Judul di SAKA', $article->title);
        $this->assertSame('Isi di SAKA.', $article->content);
        $this->assertSame('articles/sampul.webp', $article->cover_image);
        $this->assertDatabaseCount('articles', 1);
        $this->assertSame(['artikel-lama'], $site->refresh()->article_sync_slugs);

        $published = null;
        $this->artisan('saka:sync-articles')->assertSuccessful();
        $this->assertSame('2026-12-23 17:00:00', $article->refresh()->published_at->toDateTimeString());
    }

    public function test_it_imports_new_articles_after_publication_once_with_their_cover(): void
    {
        $site = Website::create([
            'name' => 'Souvenir Lebaran', 'slug' => 'souvenir-lebaran', 'domain' => 'souvenirlebaran.web.id',
            'api_key' => 'test', 'is_active' => true,
        ]);
        $origin = 'https://'.$site->domain;
        $listed = false;
        $public = false;
        $cover = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO/aF1sAAAAASUVORK5CYII=');
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($origin, &$listed, &$public, $cover) {
            return match ($request->url()) {
                $origin.'/sitemap.xml' => Http::response('<urlset><url><loc>'.$origin.'/blog/artikel-lama</loc></url></urlset>'),
                $origin.'/blog' => Http::response($listed ? '<main><a href="artikel-baru.html">Baru</a></main>' : '<main></main>', 200, ['Content-Type' => 'text/html']),
                $origin.'/blog/artikel-baru' => $public
                    ? Http::response('<link rel="canonical" href="'.$origin.'/blog/artikel-baru"><meta property="og:image" content="/assets/cover.png"><main><h1>Artikel baru</h1><article class="lb-article-body"><p>Pembuka artikel.</p><h2>Subjudul</h2><p>Isi artikel yang diambil.</p></article></main>', 200, ['Content-Type' => 'text/html'])
                    : Http::response([], 404),
                $origin.'/assets/cover.png' => Http::response($cover, 200, ['Content-Type' => 'image/png']),
            };
        });

        $this->artisan('saka:sync-articles')->assertSuccessful();
        $this->assertSame(['artikel-lama'], $site->refresh()->article_sync_slugs);
        $this->assertDatabaseCount('articles', 0);

        $listed = true;
        $this->artisan('saka:sync-articles')->assertSuccessful();
        $this->assertDatabaseCount('articles', 0);

        $public = true;
        $this->artisan('saka:sync-articles')->assertSuccessful();
        $article = $site->articles()->sole();
        $this->assertSame('Artikel baru', $article->title);
        $this->assertSame($origin.'/blog/artikel-baru', $article->source_url);
        $this->assertStringContainsString('Isi artikel yang diambil.', $article->content);
        $this->assertSame('heading', $article->editableLayout()['blocks'][0]['type']);
        Storage::disk('public')->assertExists($article->cover_image);

        $this->artisan('saka:sync-articles')->assertSuccessful();
        $this->assertDatabaseCount('articles', 1);
        $article->delete();
        $this->artisan('saka:sync-articles')->assertSuccessful();
        $this->assertDatabaseCount('articles', 0);
    }

    public function test_totebag_import_fills_an_already_monitored_site_without_duplicates(): void
    {
        $site = Website::create([
            'name' => 'Totebag', 'slug' => 'totebag', 'domain' => 'totebag.my.id',
            'api_key' => 'test', 'is_active' => true,
        ]);
        $site->forceFill(['article_sync_slugs' => ['panduan-tas']])->save();
        config(['services.github.site_tokens' => ['totebag.my.id' => 'test-token']]);
        $origin = 'https://totebag.my.id';
        $www = 'https://www.totebag.my.id';
        $github = 'https://api.github.com/repos/Akbar-website/totebag/contents';
        $sitemap = '<urlset><url><loc>'.$www.'/produk</loc></url><url><loc>'.$www.'/produk/tas-kanvas</loc></url>'
            .'<url><loc>'.$www.'/blog/panduan-tas</loc></url></urlset>';
        $cover = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO/aF1sAAAAASUVORK5CYII=');
        Storage::fake('public');
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($origin, $www, $github, $sitemap, $cover) {
            return match ($request->url()) {
                $github.'/sitemap.xml?ref=main' => Http::response(['type' => 'file', 'sha' => 'test', 'content' => base64_encode($sitemap)]),
                $github.'/blog?ref=main' => Http::response([['type' => 'file', 'name' => 'panduan-tas.html']]),
                $www.'/sitemap.xml', $origin.'/sitemap.xml' => Http::response($sitemap),
                $www.'/assets/js/catalog-data.js' => Http::response("window.TOTEBAG_CATALOG = [\n"
                    .'{"id":"tas-kanvas","name":"Tas kanvas","category":"Kanvas","img":"assets/img/tas.png"}'
                    ."\n];\n"),
                $www.'/assets/img/tas.png' => Http::response($cover),
                $origin.'/blog' => Http::response('<main></main>', 200, ['Content-Type' => 'text/html']),
                $origin.'/blog/panduan-tas' => Http::response('<main><article><h1>Panduan tas</h1><p>Isi artikel.</p></article></main>', 200, ['Content-Type' => 'text/html']),
            };
        });

        $this->artisan('saka:import-totebag')->assertSuccessful();
        $this->artisan('saka:import-totebag')->expectsOutput('Totebag mengimpor 0 produk dan 0 artikel baru.')->assertSuccessful();
        $this->assertSame('Akbar-website', $site->repository()->sole()->owner);
        $this->assertSame('Panduan tas', $site->articles()->sole()->title);
        $product = $site->products()->sole();
        $this->assertNull($product->public_price);
        Storage::disk('public')->assertExists($product->cover_image);
    }
}

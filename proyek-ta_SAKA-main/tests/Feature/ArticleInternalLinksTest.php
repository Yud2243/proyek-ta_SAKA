<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleInternalLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_internal_links_use_published_pages_in_the_selected_website(): void
    {
        $site = $this->website('goodie', 'goodiebag.web.id');
        $other = $this->website('lain', 'lain.test');
        $title = 'Tas Kanvas';
        $match = $site->articles()->create(['title' => $title, 'slug' => 'tas-kanvas', 'content' => 'Isi', 'status' => 'published', 'source_url' => 'https://goodiebag.web.id/blog/tas-kanvas']);
        $site->articles()->create(['title' => 'Tas Kanvas Kecil', 'slug' => 'tas-kanvas-kecil', 'content' => 'Isi', 'status' => 'draft', 'source_url' => 'https://goodiebag.web.id/blog/tas-kanvas-kecil']);
        $site->articles()->create(['title' => 'Tas Kanvas Besar', 'slug' => 'tas-kanvas-besar', 'content' => 'Isi', 'status' => 'published', 'source_url' => 'https://lain.test/blog/tas-kanvas-besar']);
        $other->articles()->create(['title' => $title, 'slug' => 'tas-kanvas-lain', 'content' => 'Isi', 'status' => 'published', 'source_url' => 'https://lain.test/blog/tas-kanvas']);
        $user = User::factory()->create(['role' => 'admin']);
        $site->admins()->attach($user, ['permissions' => json_encode(['view_website', 'read_article', 'create_article'], JSON_THROW_ON_ERROR)]);
        $this->actingAs($user);

        $route = route('articles.internal-links');
        $paragraph = 'Tas kanvas mudah disimpan. Tas kanvas dapat dilipat.';
        $payload = ['website_id' => $site->id, 'title' => 'Tips menyimpan tas kanvas', 'paragraphs' => [$paragraph]];
        $this->postJson($route, $payload)->assertOk()->assertJsonPath('count', 1)
            ->assertJsonPath('parts.0.1.url', $match->source_url)->assertJsonPath('parts.0.1.text', 'Tas kanvas')
            ->assertJsonMissingPath('parts.0.2.url');
        $this->postJson($route, $payload + ['article_id' => $match->id])->assertOk()->assertJsonPath('count', 0);
        $this->postJson($route, array_replace($payload, ['website_id' => $other->id]))->assertForbidden();
    }

    public function test_published_article_sends_generated_links_and_saves_them_in_saka(): void
    {
        $site = $this->website('goodie', 'goodiebag.web.id');
        $site->repository()->create(['owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $target = $site->products()->create(['name' => 'Tas Kanvas', 'slug' => 'tas-kanvas', 'price' => 9000, 'status' => 'published', 'source_url' => 'https://goodiebag.web.id/produk/tas-kanvas']);
        config(['services.github.site_tokens' => ['goodiebag.web.id' => 'test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $expected = [['url' => $target->source_url, 'title' => 'Tas Kanvas', 'anchor' => 'tas kanvas']];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($expected) {
            if ($request->method() === 'PUT') {
                $article = json_decode(base64_decode($request['content']), true)['articles']['panduan-bahan'];
                $this->assertSame($expected, $article['internal_links']);
                return Http::response(['commit' => ['sha' => 'commit']]);
            }
            if (str_contains($request->url(), '/contents/blog/')) return Http::response([], 404);
            $content = str_contains($request->url(), 'saka-created-content.json')
                ? '{"version":1,"products":{},"articles":{}}' : "require('./saka-article-links.cjs');";
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });

        $this->post(route('articles.store'), [
            'title' => 'Panduan Bahan', 'content' => 'Coba gunakan tas kanvas.', 'structured_article' => '1',
            'auto_internal_links' => '1', 'status' => 'published', 'website_ids' => [$site->id],
        ])->assertSessionHasNoErrors();
        $article = Article::where('slug', 'panduan-bahan')->firstOrFail();
        $this->assertSame($expected, $article->body_layout['links']);
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT');
    }

    private function website(string $slug, string $domain): Website
    {
        return Website::create(['name' => $slug, 'slug' => $slug, 'domain' => $domain, 'api_key' => $slug.'-key', 'is_active' => true]);
    }
}

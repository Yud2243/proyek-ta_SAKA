<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SouvenirOnlineArticleEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_edit_is_sent_and_reported_as_unverified(): void
    {
        [$site, $article] = $this->fixture();
        $this->fakeGithub();
        $this->put(route('articles.update', $article), ['title' => 'Judul baru', 'content' => 'Isi baru', 'status' => 'published', 'published_at' => '2026-11-10T10:00', 'website_ids' => [$site->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'belum diverifikasi'));
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'title' => 'Judul baru']);
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT' || ! str_contains($request->url(), 'saka-article-edits.json')) return false;
            $item = json_decode(base64_decode($request['content']), true)['articles']['artikel-uji'];
            return $item['title'] === 'Judul baru' && $item['content'] === 'Isi baru';
        });
    }

    public function test_failed_commit_keeps_old_article(): void
    {
        [$site, $article] = $this->fixture();
        $this->fakeGithub(true);
        $this->from('/articles')->put(route('articles.update', $article), ['title' => 'Tidak tersimpan', 'content' => 'Isi lama', 'status' => 'published', 'published_at' => '2026-11-10T10:00', 'website_ids' => [$site->id]])->assertSessionHasErrors('online_edit');
        $this->assertDatabaseHas('articles', ['id' => $article->id, 'title' => 'Judul lama']);
    }

    private function fixture(): array
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $article = Article::create(['title' => 'Judul lama', 'slug' => 'artikel-uji', 'content' => 'Isi lama', 'status' => 'published', 'published_at' => '2026-11-10 10:00:00', 'source_url' => 'https://souvenirpernikahan.web.id/blog/artikel-uji']);
        $article->websites()->attach($site);
        return [$site, $article];
    }

    private function fakeGithub(bool $conflict = false): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($conflict) {
            if ($request->method() === 'PUT') return $conflict ? Http::response([], 409) : Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'new-sha']]);
            $content = str_contains($request->url(), 'saka-article-edits.json') ? '{"version":1,"articles":{}}' : 'sample';
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });
    }
}

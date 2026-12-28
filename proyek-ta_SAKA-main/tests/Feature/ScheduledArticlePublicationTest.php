<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScheduledArticlePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_article_stays_private_until_due_and_recovers_an_already_committed_publication(): void
    {
        $site = $this->site();
        $manifest = ['version' => 1, 'products' => [], 'articles' => []];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$manifest) {
            if ($request->method() === 'PUT') {
                $manifest = json_decode(base64_decode($request['content']), true, flags: JSON_THROW_ON_ERROR);

                return Http::response(['content' => ['sha' => 'blob']]);
            }
            if (str_contains($request->url(), '/contents/blog/')) {
                return Http::response([], 404);
            }
            $content = match (true) {
                str_contains($request->url(), 'saka-created-content.json') => json_encode($manifest, JSON_THROW_ON_ERROR),
                str_contains($request->url(), 'saka-deleted-articles.json') => '{"version":1,"slugs":[]}',
                default => 'builder',
            };

            return $this->file($content);
        });

        $this->post(route('articles.store'), $this->form($site))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, '21/12/2026 10:05 WIB'));
        $article = Article::where('slug', 'artikel-terjadwal')->firstOrFail();
        $this->assertSame('draft', $article->status);
        $this->assertNull($article->source_url);
        $this->assertSame('2026-12-21 03:05:00', $article->publicationSchedule->publish_at->toDateTimeString());
        $this->get(route('articles.index'))->assertOk()->assertSee('Terjadwal');
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        Http::assertNothingSent();

        $this->travel(5)->minutes();
        $this->artisan('saka:publish-scheduled-articles')->assertFailed();
        $this->assertSame('draft', $article->fresh()->status);
        $this->assertNotNull($article->publicationSchedule()->firstOrFail()->last_error);
        $this->assertSame('Artikel Terjadwal', $manifest['articles']['artikel-terjadwal']['title']);

        $this->travel(5)->minutes();
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertDatabaseHas('articles', [
            'id' => $article->id, 'status' => 'published',
            'source_url' => 'https://souvenirpernikahan.web.id/blog/artikel-terjadwal',
        ]);
        $this->assertDatabaseMissing('article_schedules', ['article_id' => $article->id]);
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'PUT'));
    }

    public function test_scheduled_edit_keeps_the_original_online_article_until_due(): void
    {
        $site = $this->site();
        $article = $site->articles()->create([
            'title' => 'Versi lama', 'slug' => 'artikel-lama', 'content' => 'Isi lama',
            'status' => 'published', 'published_at' => '2026-12-01 08:00:00',
            'source_url' => 'https://souvenirpernikahan.web.id/blog/artikel-lama',
        ]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->method() === 'PUT') {
                $this->assertStringContainsString('saka-article-edits.json', $request->url());
                $edit = json_decode(base64_decode($request['content']), true, flags: JSON_THROW_ON_ERROR);
                $this->assertSame('Versi baru', $edit['articles']['artikel-lama']['title']);

                return Http::response(['commit' => ['sha' => 'edit-commit'], 'content' => ['sha' => 'blob']]);
            }

            return $this->file(str_contains($request->url(), 'saka-article-edits.json') ? '{"version":1,"articles":{}}' : 'builder');
        });

        $this->put(route('articles.update', $article), array_replace($this->form($site), ['title' => 'Versi baru']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Versi lama', $article->fresh()->title);
        $this->get(route('articles.edit', $article))->assertOk()->assertSee('Versi baru')->assertSee('Batalkan jadwal');
        Http::assertNothingSent();

        $this->travel(5)->minutes();
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertDatabaseHas('articles', [
            'id' => $article->id, 'title' => 'Versi baru', 'published_at' => '2026-12-01 08:00:00',
        ]);
        $this->assertDatabaseMissing('article_schedules', ['article_id' => $article->id]);
    }

    public function test_past_schedules_are_rejected_and_cancelled_schedules_never_publish(): void
    {
        $site = $this->site();
        Http::preventStrayRequests();
        Http::fake();

        $this->post(route('articles.store'), array_replace($this->form($site), ['scheduled_at' => '2026-12-21T09:59']))
            ->assertSessionHasErrors('scheduled_at');
        $this->post(route('articles.store'), $this->form($site))->assertSessionHasNoErrors();
        $article = Article::firstOrFail();
        $this->put(route('articles.update', $article), array_replace($this->form($site), ['scheduled_at' => '2026-12-24T10:05']))
            ->assertSessionHasNoErrors();
        $this->assertSame('2026-12-24 03:05:00', $article->publicationSchedule()->sole()->publish_at->toDateTimeString());
        $this->travel(6)->minutes();
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        Http::assertNothingSent();

        $this->delete(route('articles.schedule.destroy', $article))->assertRedirect(route('articles.edit', $article));
        $this->travelTo(Carbon::parse('2026-12-24T03:06:00Z'));
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertSame('draft', $article->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_rescheduling_an_online_article_hides_and_restores_only_that_article(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23T04:00:00Z'));
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create([
            'name' => 'Parcel Lebaran', 'slug' => 'parcel-lebaran', 'domain' => 'parcellebaran.web.id',
            'api_key' => 'test-key', 'is_active' => true,
        ]);
        $site->repository()->create([
            'owner' => 'fidarahmawanti-bit', 'repository' => 'parcel-lebaran', 'branch' => 'main',
            'product_directory' => 'paket', 'article_directory' => 'blog',
        ]);
        $article = $site->articles()->create([
            'title' => 'Artikel lama', 'slug' => 'artikel-lama', 'content' => 'Isi lama',
            'status' => 'published', 'published_at' => '2026-12-22 09:00:00',
            'source_url' => 'https://parcellebaran.web.id/blog/artikel-lama',
        ]);
        $manifest = ['version' => 1, 'products' => [], 'articles' => [], 'deletedArticles' => ['artikel-lain']];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$manifest) {
            if ($request->method() === 'PUT') {
                $this->assertStringContainsString('saka-created-content.json', $request->url());
                $manifest = json_decode(base64_decode($request['content']), true, flags: JSON_THROW_ON_ERROR);

                return Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'blob']]);
            }
            $content = match (true) {
                str_contains($request->url(), 'saka-created-content.json') => json_encode($manifest, JSON_THROW_ON_ERROR),
                str_contains($request->url(), 'vercel.json') => '{"buildCommand":"node scripts/saka-static-content.cjs","outputDirectory":"saka-dist"}',
                default => 'manifest.deletedArticles',
            };

            return $this->file($content);
        });

        $this->put(route('articles.update', $article), array_replace($this->form($site), [
            'title' => 'Judul untuk besok', 'scheduled_at' => '2026-12-24T08:00',
        ]))->assertSessionHasNoErrors();
        $this->assertFalse(Article::published()->whereKey($article->id)->exists());
        Http::assertNothingSent();

        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertSame(['artikel-lain', 'artikel-lama'], $manifest['deletedArticles']);
        $this->assertTrue($manifest['scheduledArticles']['artikel-lama']['legacy']);
        $this->assertNotNull($article->publicationSchedule()->sole()->hide_requested_at);
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertCount(1, Http::recorded(fn (Request $request) => $request->method() === 'PUT'));

        $this->travelTo(Carbon::parse('2026-12-24T01:00:00Z'));
        $this->artisan('saka:publish-scheduled-articles')->assertSuccessful();
        $this->assertSame(['artikel-lain'], $manifest['deletedArticles']);
        $this->assertArrayNotHasKey('scheduledArticles', $manifest);
        $this->assertSame('Judul untuk besok', $manifest['articleEdits']['artikel-lama']['title']);
        $this->assertTrue(Article::published()->whereKey($article->id)->exists());
        $this->assertDatabaseMissing('article_schedules', ['article_id' => $article->id]);
        $this->assertCount(2, Http::recorded(fn (Request $request) => $request->method() === 'PUT'));
    }

    private function form(Website $site): array
    {
        return [
            'title' => 'Artikel Terjadwal', 'content' => 'Isi artikel',
            'status' => 'scheduled', 'scheduled_at' => '2026-12-21T10:05',
            'website_ids' => [$site->id],
        ];
    }

    private function site(): Website
    {
        $this->travelTo(Carbon::parse('2026-12-21T03:00:00Z'));
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create([
            'name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id',
            'api_key' => 'test-key', 'is_active' => true,
        ]);
        $site->repository()->create([
            'owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main',
            'product_directory' => 'produk', 'article_directory' => 'blog',
        ]);

        return $site;
    }

    private function file(string $content)
    {
        return Http::response(['type' => 'file', 'sha' => 'file-sha', 'content' => base64_encode($content)]);
    }
}

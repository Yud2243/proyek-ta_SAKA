<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArticleLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_article_list_shows_the_indonesian_publication_date(): void
    {
        Article::create([
            'title' => 'Artikel Goodie Bag',
            'slug' => 'artikel-goodie-bag',
            'content' => 'Isi artikel.',
            'status' => 'published',
            'published_at' => '2026-12-20 17:00:00',
        ]);

        $this->actingAs(User::factory()->create(['role' => 'super_admin']))
            ->get(route('articles.index'))
            ->assertOk()
            ->assertSee('<time datetime="2026-12-21">21 Desember 2026</time>', false)
            ->assertDontSee('20 Desember 2026');
    }

    public function test_complete_template_is_published_with_optional_tables_and_the_saved_photo(): void
    {
        Storage::fake('public');
        config(['services.github.site_tokens' => ['goodiebag.web.id' => 'test-token']]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create([
            'name' => 'Goodie Bag', 'slug' => 'goodie-bag', 'domain' => 'goodiebag.web.id',
            'api_key' => 'test-key', 'is_active' => true,
        ]);
        $site->repository()->create([
            'owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main',
            'product_directory' => 'produk', 'article_directory' => 'blog',
        ]);
        Http::preventStrayRequests();
        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            if ($request->method() === 'PUT') {
                return Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'blob']]);
            }
            if (str_contains($request->url(), '/contents/blog/')) {
                return Http::response([], 404);
            }
            $content = str_contains($request->url(), 'saka-created-content.json')
                ? '{"version":1,"products":{},"articles":{}}'
                : 'saka-article-template.cjs';

            return Http::response(['type' => 'file', 'sha' => 'file-sha', 'content' => base64_encode($content)]);
        });
        $this->get(route('articles.create', ['website' => $site->id]))->assertOk()
            ->assertSee('Tanpa tabel')->assertSee('Pakai tabel')->assertSee('Publikasi sekarang')
            ->assertSee('Terjadwal')->assertSee('name="scheduled_at"', false);
        $photo = UploadedFile::fake()->createWithContent('foto.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aC6sAAAAASUVORK5CYII='
        ));
        $form = [
            'title' => 'Panduan teknik logo', 'content' => 'Isi pembuka.', 'website_ids' => [$site->id], 'status' => 'published',
            'structured_article' => '1', 'article_template' => '1', 'article_author' => 'Penulis Uji',
            'article_highlights' => "Bandingkan sampel.\nCatat hasil.", 'article_with_table' => '1',
            'article_blocks' => [
                ['type' => 'table', 'columns' => 'Teknik | Hasil', 'rows' => 'Bordir | Bertekstur'],
                ['type' => 'image', 'photo' => $photo, 'caption' => 'Contoh sampel'],
                ['type' => 'faq', 'text' => 'Perlu sampel?', 'answer' => 'Ya.'],
            ],
        ];
        $this->post(route('articles.store'), $form)->assertSessionHasNoErrors();
        $article = Article::where('slug', 'panduan-teknik-logo')->sole();
        $this->assertSame(['Bordir', 'Bertekstur'], $article->body_layout['blocks'][0]['rows'][0]);
        Storage::disk('public')->assertExists($article->body_layout['blocks'][1]['image']);
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            if ($request->method() !== 'PUT' || ! str_contains($request->url(), 'saka-created-content.json')) {
                return false;
            }
            $item = json_decode(base64_decode($request['content']), true)['articles']['panduan-teknik-logo']['template'];

            return $item['author'] === 'Penulis Uji' && $item['published_at'] !== null
                && $item['blocks'][0]['columns'] === ['Teknik', 'Hasil']
                && str_starts_with($item['blocks'][1]['image'], '/assets/images/saka/')
                && $item['blocks'][2]['answer'] === 'Ya.';
        });

        $form['title'] = 'Artikel tanpa tabel';
        $form['status'] = 'draft';
        $form['article_with_table'] = '0';
        unset($form['article_blocks'][1]);
        $this->post(route('articles.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(['faq'], array_column(Article::where('slug', 'artikel-tanpa-tabel')->sole()->body_layout['blocks'], 'type'));
    }

    public function test_article_sections_and_photo_survive_saving_and_reordering(): void
    {
        Storage::fake('public');
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create([
            'name' => 'Pernikahan', 'slug' => 'souvenir-pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true,
        ]);
        $this->get(route('articles.create'))->assertOk()->assertSeeInOrder([
            'id="title"', 'id="cover_image"', 'id="excerpt"', 'id="content"', 'data-article-blocks', 'data-article-preview',
        ], false);
        $photo = UploadedFile::fake()->createWithContent('bingkisan.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aC6sAAAAASUVORK5CYII='
        ));
        $form = [
            'title' => 'Panduan Bingkisan', 'excerpt' => 'Ringkasan artikel', 'content' => 'Paragraf pembuka.',
            'structured_article' => '1', 'status' => 'draft', 'website_ids' => [$site->id],
            'article_blocks' => [
                ['type' => 'heading', 'text' => 'Memilih kemasan'],
                ['type' => 'paragraph', 'text' => 'Gunakan ukuran yang sesuai.'],
                ['type' => 'image', 'photo' => $photo, 'caption' => 'Foto contoh kemasan.'],
            ],
        ];

        $this->post(route('articles.store'), $form)->assertSessionHasNoErrors()->assertRedirect(route('articles.index'));
        $article = Article::where('slug', 'panduan-bingkisan')->firstOrFail();
        $this->assertSame("Paragraf pembuka.\n\nMemilih kemasan\n\nGunakan ukuran yang sesuai.", $article->content);
        $image = $article->body_layout['blocks'][2]['image'];
        Storage::disk('public')->assertExists($image);
        $this->get(route('articles.edit', $article))->assertOk()->assertSee('Paragraf pembuka.')->assertSee($image);
        $cover = 'articles/sampul-bingkisan.png';
        Storage::disk('public')->copy($image, $cover);
        $article->update(['cover_image' => $cover]);
        $this->get(route('articles.index'))->assertOk()
            ->assertSeeInOrder(['class="ui-article-gallery"', 'class="ui-article-card-cover"', 'data-animated-content-photo', asset('storage/'.$cover)], false);

        $form['article_blocks'] = [
            ['type' => 'heading', 'text' => 'Memilih kemasan'],
            ['type' => 'image', 'existing' => $image, 'caption' => 'Foto contoh kemasan.'],
            ['type' => 'paragraph', 'text' => 'Gunakan ukuran yang sesuai.'],
        ];
        $edit = route('articles.update', $article);
        $this->put($edit, $form)->assertSessionHasNoErrors();
        $this->assertSame($image, $article->refresh()->body_layout['blocks'][1]['image']);

        $form['article_blocks'][1]['existing'] = 'articles/body/foto-artikel-lain.png';
        $this->put($edit, $form)->assertSessionHasErrors('article_blocks.1.photo');
        $this->assertSame($image, $article->refresh()->body_layout['blocks'][1]['image']);

        config(['app.env' => 'local']);
        $article->update(['status' => 'published', 'published_at' => now()]);
        $this->get(route('sites.preview', ['site' => $site->slug, 'type' => 'artikel', 'slug' => $article->slug]))
            ->assertOk()->assertSee('href="#bagian-1"', false)
            ->assertSeeInOrder([
                'class="ui-content-photo-full"', 'data-animated-content-photo', asset('storage/'.$cover),
                'Ringkasan artikel', 'Paragraf pembuka.', 'Daftar isi', '<h2 id="bagian-1">Memilih kemasan</h2>',
                'class="ui-content-photo-full"', 'data-animated-content-photo', asset('storage/'.$image),
                'Foto contoh kemasan.', 'Gunakan ukuran yang sesuai.',
            ], false);
    }

    public function test_a_long_article_can_be_edited_without_losing_its_blocks(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $site = Website::create([
            'name' => 'Parcel', 'slug' => 'parcel', 'domain' => 'parcellebaran.web.id',
            'api_key' => 'test-key', 'is_active' => true,
        ]);
        $blocks = array_map(fn (int $number) => ['type' => 'paragraph', 'text' => "Bagian {$number}."], range(1, 125));
        $article = Article::create([
            'title' => 'Panduan panjang', 'slug' => 'panduan-panjang', 'status' => 'draft',
            'content' => "Pembuka.\n\n".implode("\n\n", array_column($blocks, 'text')),
            'body_layout' => ['intro' => 'Pembuka.', 'blocks' => $blocks],
        ]);
        $article->websites()->attach($site);

        $blocks[124]['text'] = 'Bagian terakhir diperbarui.';
        $this->put(route('articles.update', $article), [
            'title' => $article->title, 'content' => 'Pembuka.', 'website_ids' => [$site->id],
            'status' => 'draft', 'structured_article' => '1', 'article_blocks' => $blocks,
        ])->assertSessionHasNoErrors();

        $this->assertSame($blocks, $article->refresh()->editableLayout()['blocks']);
    }
}

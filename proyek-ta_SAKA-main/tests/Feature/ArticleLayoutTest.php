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
}

<?php

namespace Tests\Feature;

use App\Support\PublicArticlePage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RootIntegrationTest extends TestCase
{
    private const ARTICLE = <<<'HTML'
        <main>
            <div class="lb-blog-container lb-article-doc">
                <header><h1>Hampers kantor</h1><p>Nama penulis</p></header>
                <div class="lb-toc"><ul><li>Daftar isi</li></ul></div>
                <h2>Bahan</h2><p>Pilih kemasan yang kokoh.</p>
                <div class="lb-cta-box my-4"><p>Hubungi kami</p></div>
            </div>
        </main>
        HTML;

    public function test_lebaran_import_reads_the_integration_under_the_application_root(): void
    {
        Http::preventStrayRequests();
        $original = base_path();
        $temporary = sys_get_temp_dir().'/saka-import-'.bin2hex(random_bytes(12));
        $site = $temporary.'/integrations/website-lebaran';

        try {
            File::ensureDirectoryExists($site.'/paket');
            File::ensureDirectoryExists($site.'/blog');
            File::put($site.'/paket/premium.html', '<main><h1>Premium</h1><p class="price">Rp 80.000</p></main>');
            File::put($site.'/blog/kantor.html', self::ARTICLE);
            File::put($site.'/blog/hadiah.html', '<main><h1>Hadiah</h1><article class="lb-article-body"><p>Isi artikel.</p></article></main>');

            $this->app->setBasePath($temporary);
            $this->artisan('saka:import-lain', ['site' => 'lebaran'])
                ->expectsOutput('1 produk dan 2 artikel terbaca; 0 halaman dilewati.')
                ->assertSuccessful();
        } finally {
            $this->app->setBasePath($original);
            File::deleteDirectory($temporary);
        }
    }

    public function test_lebaran_article_sync_excludes_navigation_and_promotions(): void
    {
        $domain = 'souvenirlebaran.web.id';
        $article = PublicArticlePage::parse(self::ARTICLE, 'https://'.$domain.'/blog/kantor', $domain, 'kantor');

        $this->assertSame('Hampers kantor', $article['title']);
        $this->assertSame(['Bahan', 'Pilih kemasan yang kokoh.'], array_column($article['blocks'], 'text'));
    }
}

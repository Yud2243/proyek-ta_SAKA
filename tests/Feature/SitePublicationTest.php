<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class SitePublicationTest extends \Tests\TestCase
{
    use RefreshDatabase;

    public static function sites(): iterable
    {
        yield 'souvenirpernikahan.web.id' => ['Yud2243/souvenir-pernikahan', 'main', 'souvenirpernikahan.web.id', 'produk'];
        yield 'hamperslebaran.biz.id' => ['laudyaregina32-art/hampers-lebaran', 'main', 'hamperslebaran.biz.id', 'paket'];
        yield 'parcellebaran.web.id' => ['fidarahmawanti-bit/parcel-lebaran', 'main', 'parcellebaran.web.id', 'paket'];
        yield 'goodiebag.web.id' => ['Devaliana04/goodebag-custom', 'main', 'goodiebag.web.id', 'produk'];
        yield 'souvenirwisuda.web.id' => ['napis115/souvenir-wisudaa', 'master', 'souvenirwisuda.web.id', 'paket'];
        yield 'souvenirlebaran.web.id' => ['samidgtg101/website-lebaran', 'main', 'souvenirlebaran.web.id', 'paket'];
        yield 'totebag.my.id' => ['Akbar-website/totebag', 'main', 'totebag.my.id', 'produk'];
    }

    public function fixture($r, $b, $d, $p)
    {
        [$o,$repo] = explode('/', $r);
        $w = Website::create(['name' => $repo, 'slug' => $repo, 'domain' => $d, 'api_key' => 'qa-only', 'is_active' => true]);
        $w->repository()->create(['owner' => $o, 'repository' => $repo, 'branch' => $b, 'product_directory' => $p, 'article_directory' => 'blog', 'image_directory' => 'assets/images']);

        return $w;
    }

    #[DataProvider('sites')]
    public function test_rest_crud_writes_the_right_repository_and_public_feed($r, $b, $d, $p): void
    {
        $w = $this->fixture($r, $b, $d, $p);
        $repo = $w->slug;
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        config(['services.github.token' => 'qa-local']);
        Storage::fake('public');
        Http::preventStrayRequests();
        $state = [
            'saka-created-content.json' => '{"version":1,"products":{},"articles":{}}',
            'saka-deleted-products.json' => '{"version":1,"slugs":[]}',
            'saka-deleted-articles.json' => '{"version":1,"slugs":[]}',
            'saka-article-edits.json' => '{"version":1,"articles":{}}',
            'saka-product-edits.json' => '{"version":1,"products":{}}',
            'vercel.json' => '{"buildCommand":"node scripts/saka-build.cjs","outputDirectory":"saka-dist"}',
        ];
        $calls = [];
        Http::fake(function ($req) use (&$state, &$calls, $r, $b) {
            $prefix = "https://api.github.com/repos/$r/contents/";
            $this->assertStringStartsWith($prefix, $req->url());
            $path = rawurldecode(explode('?', substr($req->url(), strlen($prefix)))[0]);
            $this->assertStringNotContainsString('..', $path);
            $old = $state[$path] ?? (str_ends_with($path, '.cjs') ? 'builder' : null);
            $sha = $old === null ? null : sha1($old);
            if ($req->method() === 'PUT') {
                $this->assertSame($b, $req['branch']);
                $this->assertSame($sha, $req['sha'] ?? null);
                $state[$path] = base64_decode($req['content']);
                $calls[] = $path;

                return Http::response(['commit' => ['sha' => sha1($path)], 'content' => ['sha' => sha1($state[$path])]], $old === null ? 201 : 200);
            }
            $this->assertSame('GET', $req->method());
            if ($old === null) {
                return Http::response([], 404);
            }

            return Http::response(['type' => 'file', 'sha' => $sha, 'content' => base64_encode($old)]);
        });
        $this->withToken(auth()->user()->createToken('qa')->plainTextToken);
        foreach (['products' => 'name', 'articles' => 'title'] as $type => $field) {
            $path = "/api/v1/websites/$w->slug/$type";
            $pub = "/api/v1/sites/$w->slug/$type";
            $form = [$field => 'SAKA QA', 'status' => 'published'] + ($type == 'products' ? ['price' => 12347, 'public_price' => 67000] : ['content' => 'Konten uji']);
            $id = $this->postJson($path, $form)->assertCreated()->assertJsonPath('publication.publication_status', 'commit_succeeded')->json('data.id');
            $this->getJson("$path/$id")->assertOk()->assertJsonPath("data.$field", 'SAKA QA');
            $this->getJson($pub, ['X-Site-Key' => 'wrong'])->assertUnauthorized();
            $feed = $this->getJson($pub, ['X-Site-Key' => 'qa-only'])->assertOk()->assertJsonPath("data.0.$field", 'SAKA QA');
            if ($type == 'products') {
                $feed->assertJsonPath('data.0.price', 67000)->assertDontSee('12347');
            }
            $this->putJson("$path/$id", [$field => 'SAKA Revisi'])->assertOk()->assertJsonPath("data.$field", 'SAKA Revisi');
            $this->getJson($pub, ['X-Site-Key' => 'qa-only'])->assertOk()->assertJsonPath("data.0.$field", 'SAKA Revisi');
            $this->assertStringContainsString('SAKA Revisi', implode('', $state));
            $this->assertStringNotContainsString('12347', implode('', $state));
            $this->deleteJson("$path/$id")->assertOk();
            $this->getJson("$path/$id")->assertNotFound();
            $this->getJson($pub, ['X-Site-Key' => 'qa-only'])->assertOk()->assertJsonCount(0, 'data');
        }
        $this->assertGreaterThanOrEqual(6, count($calls));
        $this->assertDatabaseCount('publication_checks', 6);
        $this->assertSame(2, DB::table('publication_checks')->where('removed', true)->count());
    }

    public function test_verification_requires_correct_build_listing_and_detail(): void
    {
        $sha = str_repeat('a', 40);
        $site = $this->fixture('laudyaregina32-art/hampers-lebaran', 'main', 'hamperslebaran.biz.id', 'paket');
        $row = ['website_id' => $site->id, 'domain' => $site->domain, 'commit_sha' => $sha, 'caption' => 'Paket Baru', 'removed' => false, 'path' => '/paket/baru', 'created_at' => now(), 'updated_at' => now()];
        DB::table('publication_checks')->insert($row);
        Http::preventStrayRequests();
        Http::fake([
            '*/saka-release.json' => Http::sequence()->push(['commit' => str_repeat('b', 40)])->push(['commit' => $sha])->push(['commit' => $sha])->push(['commit' => $sha]),
            '*/paket/baru' => Http::sequence()->push('<main><h1>Paket Baru</h1></main>')->push('<main><h1>Paket Baru</h1></main>')->push('', 404),
            '*/paket' => Http::sequence()->push('<main></main>')->push('<main><a href="/paket/baru">Paket Baru</a></main>')->push('<main></main>'),
        ]);
        foreach (['pending', 'pending', 'verified'] as $expected) {
            $this->artisan('saka:verify-publications')->assertSuccessful();
            $this->assertDatabaseHas('publication_checks', ['status' => $expected]);
        }
        DB::table('publication_checks')->insert(array_replace($row, ['removed' => true]));
        $this->artisan('saka:verify-publications')->assertSuccessful();
        $this->assertDatabaseHas('publication_checks', ['removed' => true, 'status' => 'verified']);
    }
}

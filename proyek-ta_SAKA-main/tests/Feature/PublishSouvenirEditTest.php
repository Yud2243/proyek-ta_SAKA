<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishSouvenirEditTest extends TestCase
{
    use RefreshDatabase;

    private const INSTALL = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function test_only_the_empty_integration_commit_can_reach_main(): void
    {
        $this->fixture();
        $this->fakeGithub('{}');
        $this->artisan('saka:terapkan-edit-pernikahan', ['branch' => 'saka-edit-preview-1234567890', 'install_commit' => self::INSTALL])->assertExitCode(0);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['sha'] === self::INSTALL && $request['force'] === false);
    }

    public function test_rejects_manifest_containing_test_data(): void
    {
        $this->fixture();
        $this->fakeGithub('{"contoh":{"name":"uji"}}');
        $this->artisan('saka:terapkan-edit-pernikahan', ['branch' => 'saka-edit-preview-1234567890', 'install_commit' => self::INSTALL])->assertExitCode(1);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
    }

    private function fixture(): void
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
    }

    private function fakeGithub(string $products): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($products) {
            $url = $request->url();
            if (str_ends_with($url, '/git/ref/heads/main')) return Http::response(['object' => ['sha' => 'base']]);
            if (str_contains($url, '/git/ref/heads/saka-edit-preview-')) return Http::response(['object' => ['sha' => 'preview']]);
            if (str_ends_with($url, '/git/commits/preview')) return Http::response(['parents' => [['sha' => self::INSTALL]]]);
            if (str_ends_with($url, '/git/commits/'.self::INSTALL)) return Http::response(['parents' => [['sha' => 'base']]]);
            if (str_ends_with($url, '/commits/preview/status')) return Http::response(['state' => 'success']);
            if (str_contains($url, '/compare/')) return Http::response(['files' => [['filename' => 'scripts/saka-build.cjs'], ['filename' => 'scripts/saka-product-editor.cjs'], ['filename' => 'saka-product-edits.json']]]);
            if (str_contains($url, '/contents/saka-product-edits.json')) return Http::response(['content' => base64_encode('{"version":1,"products":'.$products.'}')]);
            if ($request->method() === 'PATCH') return Http::response([]);
            return Http::response([], 500);
        });
    }
}

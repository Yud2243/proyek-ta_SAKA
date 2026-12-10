<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishSouvenirPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_publishes_only_after_fast_forward_and_successful_preview(): void
    {
        $this->fixture();
        $this->fakeGithub('base');
        $this->artisan('saka:terapkan-pratinjau-pernikahan', ['branch' => 'saka-preview-1234567890'])->assertExitCode(0);
        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH'
            && str_ends_with($request->url(), '/git/refs/heads/main')
            && $request['sha'] === 'preview' && $request['force'] === false);
    }

    public function test_it_refuses_to_replace_newer_main(): void
    {
        $this->fixture();
        $this->fakeGithub('different-main');
        $this->artisan('saka:terapkan-pratinjau-pernikahan', ['branch' => 'saka-preview-1234567890'])->assertExitCode(1);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
    }

    private function fixture(): void
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
    }

    private function fakeGithub(string $main): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($main) {
            $url = $request->url();
            if (str_ends_with($url, '/git/ref/heads/main')) return Http::response(['object' => ['sha' => $main]]);
            if (str_contains($url, '/git/ref/heads/saka-preview-')) return Http::response(['object' => ['sha' => 'preview']]);
            if (str_ends_with($url, '/git/commits/preview')) return Http::response(['parents' => [['sha' => 'base']]]);
            if (str_ends_with($url, '/commits/preview/status')) return Http::response(['state' => 'success']);
            if ($request->method() === 'PATCH') return Http::response(['object' => ['sha' => 'preview']]);
            return Http::response([], 500);
        });
    }
}

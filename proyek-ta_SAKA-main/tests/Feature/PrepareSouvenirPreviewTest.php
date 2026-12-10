<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrepareSouvenirPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_a_preview_branch_without_touching_main(): void
    {
        config([
            'services.github.token' => 'legacy-token',
            'services.github.site_tokens' => ['souvenirpernikahan.web.id' => 'wedding-token'],
        ]);
        $website = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $website->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $config = json_decode(file_get_contents(base_path('../integrations/souvenir-pernikahan/vercel.json')), true);
        unset($config['buildCommand'], $config['outputDirectory']);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($config) {
            $url = $request->url();
            if (str_contains($url, '/contents/vercel.json')) return Http::response(['type' => 'file', 'sha' => 'old-file', 'content' => base64_encode(json_encode($config))]);
            if (str_contains($url, '/contents/')) return Http::response([], 404);
            if (str_contains($url, '/git/ref/heads/main')) return Http::response(['object' => ['sha' => 'base-sha']]);
            if (str_contains($url, '/git/commits/base-sha')) return Http::response(['tree' => ['sha' => 'tree-sha']]);
            if (str_ends_with($url, '/git/trees')) return Http::response(['sha' => 'new-tree']);
            if (str_ends_with($url, '/git/commits')) return Http::response(['sha' => 'new-commit']);
            if (str_ends_with($url, '/git/refs')) return Http::response(['ref' => $request['ref']], 201);
            return Http::response([], 500);
        });

        $this->artisan('saka:siapkan-pratinjau-pernikahan')->assertExitCode(0);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/git/refs')
            && str_starts_with($request['ref'], 'refs/heads/saka-preview-') && $request['sha'] === 'new-commit');
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
        Http::assertNotSent(fn (Request $request) => ! $request->hasHeader('Authorization', 'Bearer wedding-token'));
    }

    public function test_missing_token_fails_before_making_github_requests(): void
    {
        config(['services.github.token' => '']);
        Http::preventStrayRequests();
        Http::fake();
        $this->artisan('saka:siapkan-pratinjau-pernikahan')->assertExitCode(1);
        Http::assertNothingSent();
    }
}

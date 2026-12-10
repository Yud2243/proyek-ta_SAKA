<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PrepareSouvenirEditPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_preview_with_test_data_without_updating_main(): void
    {
        $this->fixture();
        $baseline = file_get_contents(base_path('../integrations/souvenir-pernikahan-verification/scripts/saka-build.cjs'));
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($baseline) {
            $url = $request->url();
            if (str_contains($url, '/contents/')) {
                if (str_contains($url, 'saka-product-edits.json') || str_contains($url, 'saka-product-editor.cjs')) return Http::response([], 404);
                $content = str_contains($url, 'saka-build.cjs') ? $baseline : (str_contains($url, 'vercel.json') ? '{"buildCommand":"node scripts/saka-build.cjs","outputDirectory":"saka-dist"}' : '{}');
                return Http::response(['type' => 'file', 'sha' => 'file-sha', 'content' => base64_encode($content)]);
            }
            if (str_contains($url, '/git/ref/heads/main')) return Http::response(['object' => ['sha' => 'base-sha']]);
            if (str_contains($url, '/git/commits/base-sha')) return Http::response(['tree' => ['sha' => 'base-tree']]);
            if (str_ends_with($url, '/git/trees')) return Http::response(['sha' => $request['base_tree'] === 'base-tree' ? 'install-tree' : 'preview-tree']);
            if (str_ends_with($url, '/git/commits')) return Http::response(['sha' => $request['tree'] === 'install-tree' ? 'install-sha' : 'preview-sha']);
            if (str_ends_with($url, '/git/blobs')) return Http::response(['sha' => 'image-sha']);
            if (str_ends_with($url, '/git/refs')) return Http::response(['ref' => $request['ref']], 201);
            return Http::response([], 500);
        });
        $this->artisan('saka:pratinjau-edit-pernikahan')->assertExitCode(0);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/git/refs')
            && str_starts_with($request['ref'], 'refs/heads/saka-edit-preview-') && $request['sha'] === 'preview-sha');
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PATCH');
        Http::assertSent(function (Request $request) {
            if (! str_ends_with($request->url(), '/git/trees') || $request['base_tree'] !== 'base-tree') return false;
            foreach ($request['tree'] as $file) {
                if ($file['path'] === 'saka-product-edits.json') return json_decode($file['content'], true)['products'] === [];
            }
            return false;
        });
    }

    private function fixture(): void
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
    }
}

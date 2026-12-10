<?php

namespace Tests\Feature;

use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TestSouvenirEditPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejects_main_without_touching_github(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->artisan('saka:uji-edit-pratinjau', ['branch' => 'main'])->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_preview_commits_use_only_preview_branch_and_do_not_change_repository_configuration(): void
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $site = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $site->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->method() === 'PUT') return Http::response(['commit' => ['sha' => 'preview-commit'], 'content' => ['sha' => 'new-sha']]);
            $content = str_contains($request->url(), 'saka-product-edits.json') ? '{"version":1,"products":{}}'
                : (str_contains($request->url(), 'saka-deleted-products.json') ? '{"version":1,"slugs":[]}' : 'sample');
            return Http::response(['type' => 'file', 'sha' => 'sha', 'content' => base64_encode($content)]);
        });
        $branch = 'saka-edit-preview-1234567890';
        $this->artisan('saka:uji-edit-pratinjau', ['branch' => $branch])->assertExitCode(0);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'PUT' && $request['branch'] !== $branch);
        $this->assertSame('main', $site->repository()->first()->branch);
        $this->assertDatabaseCount('products', 0);
    }
}

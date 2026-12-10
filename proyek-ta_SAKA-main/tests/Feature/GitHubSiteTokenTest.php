<?php

namespace Tests\Feature;

use App\Models\Website;
use App\Support\GitHubContentClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GitHubSiteTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_website_uses_its_own_token_and_missing_site_uses_legacy_token(): void
    {
        config(['services.github.token' => 'legacy-token', 'services.github.site_tokens' => [
            'souvenirpernikahan.web.id' => 'wedding-token',
            'goodiebag.web.id' => 'goodie-token',
        ]]);
        $wedding = $this->website('souvenirpernikahan.web.id', 'wedding', 'wedding-repo');
        $goodie = $this->website('goodiebag.web.id', 'goodie', 'goodie-repo');
        $other = $this->website('parcellebaran.web.id', 'parcel', 'parcel-repo');
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => $request->method() === 'PUT'
            ? Http::response(['commit' => ['sha' => 'commit-sha'], 'content' => ['sha' => 'new-sha']])
            : Http::response(['type' => 'file', 'sha' => 'sha', 'content' => base64_encode('{}')]));
        $client = app(GitHubContentClient::class);
        $client->readFile($wedding, 'catalog.json');
        $client->readFile($goodie, 'catalog.json');
        $client->readFile($other, 'catalog.json');
        $client->writeFile($goodie, 'catalog.json', '{}', 'sha', 'Test');

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/wedding-repo/') && $request->hasHeader('Authorization', 'Bearer wedding-token'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/goodie-repo/') && $request->hasHeader('Authorization', 'Bearer goodie-token'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/parcel-repo/') && $request->hasHeader('Authorization', 'Bearer legacy-token'));
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_contains($request->url(), '/goodie-repo/') && $request->hasHeader('Authorization', 'Bearer goodie-token'));
        Http::assertSentCount(4);
    }

    private function website(string $domain, string $slug, string $repository): \App\Models\WebsiteRepository
    {
        $website = Website::create(['name' => $slug, 'slug' => $slug, 'domain' => $domain, 'api_key' => 'key-'.$slug, 'is_active' => true]);

        return $website->repository()->create(['owner' => 'owner', 'repository' => $repository, 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SouvenirOnlineDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_website_setup_keeps_the_product_in_saka(): void
    {
        [$website, $product] = $this->fixture();
        Http::preventStrayRequests();
        Http::fake(['api.github.com/*' => Http::response([], 404)]);

        $this->from('/products')->delete(route('products.destroy', $product))
            ->assertRedirect('/products')->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        Http::assertSentCount(1);
    }

    public function test_github_commit_precedes_local_deletion_and_does_not_claim_live_success(): void
    {
        [$website, $product] = $this->fixture();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->method() === 'GET') {
                if (str_contains($request->url(), 'vercel.json')) {
                    return Http::response(['type' => 'file', 'sha' => 'config-sha', 'content' => base64_encode('{"buildCommand":"node scripts/saka-build.cjs","outputDirectory":"saka-dist"}')]);
                }
                if (str_contains($request->url(), '/scripts/')) {
                    return Http::response(['type' => 'file', 'sha' => 'script-sha', 'content' => base64_encode('sample')]);
                }
                return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode('{"version":1,"slugs":[]}')]);
            }
            return Http::response(['commit' => ['sha' => 'new-commit'], 'content' => ['sha' => 'new-sha']]);
        });

        $this->from('/products')->delete(route('products.destroy', $product))
            ->assertRedirect('/products')->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'belum diverifikasi'));
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT') return false;
            $data = $request->data();
            return $data['sha'] === 'old-sha' && json_decode(base64_decode($data['content']), true)['slugs'] === ['contoh-produk'];
        });
    }

    public function test_invalid_source_address_never_contacts_github_or_deletes(): void
    {
        [$website, $product] = $this->fixture();
        $product->update(['source_url' => 'https://other.example/produk/contoh-produk']);
        Http::preventStrayRequests();
        Http::fake();
        $this->from('/products')->delete(route('products.destroy', $product))->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        Http::assertNothingSent();
    }

    public function test_github_conflict_keeps_product_in_saka(): void
    {
        [$website, $product] = $this->fixture();
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->method() === 'PUT') return Http::response([], 409);
            if (str_contains($request->url(), 'vercel.json')) {
                $content = '{"buildCommand":"node scripts/saka-build.cjs","outputDirectory":"saka-dist"}';
            } elseif (str_contains($request->url(), '/scripts/')) {
                $content = 'sample';
            } else {
                $content = '{"version":1,"slugs":[]}';
            }
            return Http::response(['type' => 'file', 'sha' => 'existing-sha', 'content' => base64_encode($content)]);
        });
        $this->from('/products')->delete(route('products.destroy', $product))->assertSessionHasErrors('delete');
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    private function fixture(): array
    {
        config(['services.github.token' => 'test-token']);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $website = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $website->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $product = Product::create(['name' => 'Contoh', 'slug' => 'contoh-produk', 'price' => 100, 'status' => 'published', 'source_url' => 'https://souvenirpernikahan.web.id/produk/contoh-produk']);
        $product->websites()->attach($website);

        return [$website, $product];
    }
}

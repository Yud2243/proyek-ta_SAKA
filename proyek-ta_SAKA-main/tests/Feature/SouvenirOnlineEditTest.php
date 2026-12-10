<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SouvenirOnlineEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_public_fields_and_never_sends_internal_price(): void
    {
        [$website, $product] = $this->fixture();
        $this->fakeGithub();
        $this->put(route('products.update', $product), [
            'name' => 'Nama baru', 'description' => 'Isi baru', 'price' => 12345,
            'public_price' => 99000, 'public_price_max' => 120000,
            'status' => 'published', 'website_ids' => [$website->id],
        ])->assertSessionHasNoErrors()->assertSessionHas('success', fn ($message) => str_contains($message, 'belum diverifikasi'));
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Nama baru']);
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT' || ! str_contains($request->url(), 'saka-product-edits.json')) return false;
            $item = json_decode(base64_decode($request['content']), true)['products']['contoh-produk'];
            return $item['name'] === 'Nama baru' && $item['description'] === 'Isi baru'
                && $item['public_price'] === 99000 && ! array_key_exists('price', $item) && ! str_contains(json_encode($item), '12345');
        });
    }

    public function test_failed_github_update_leaves_saka_product_unchanged(): void
    {
        [$website, $product] = $this->fixture();
        $this->fakeGithub(true);
        $this->from('/products')->put(route('products.update', $product), [
            'name' => 'Tidak tersimpan', 'price' => 12345, 'status' => 'published', 'website_ids' => [$website->id],
        ])->assertSessionHasErrors('online_edit');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Nama lama']);
    }

    public function test_image_is_uploaded_before_manifest_and_local_save(): void
    {
        [$website, $product] = $this->fixture();
        $this->fakeGithub();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $file = UploadedFile::fake()->createWithContent('foto.png', $png);
        $this->put(route('products.update', $product), [
            'name' => 'Nama lama', 'price' => 12345, 'status' => 'published', 'website_ids' => [$website->id], 'cover_image' => $file,
        ])->assertSessionHasNoErrors();
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && str_contains($request->url(), '/assets/images/saka/'));
        Http::assertSent(function (Request $request) {
            if ($request->method() !== 'PUT' || ! str_contains($request->url(), 'saka-product-edits.json')) return false;
            $path = json_decode(base64_decode($request['content']), true)['products']['contoh-produk']['image'] ?? '';
            return preg_match('~^/assets/images/saka/[a-f0-9]{64}-[a-z0-9]{12}\.png$~D', $path) === 1;
        });
    }

    private function fixture(): array
    {
        config(['services.github.token' => 'test-token', 'services.github.site_tokens' => []]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $website = Website::create(['name' => 'Pernikahan', 'slug' => 'pernikahan', 'domain' => 'souvenirpernikahan.web.id', 'api_key' => 'key', 'is_active' => true]);
        $website->repository()->create(['owner' => 'Yud2243', 'repository' => 'souvenir-pernikahan', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $product = Product::create(['name' => 'Nama lama', 'slug' => 'contoh-produk', 'price' => 12345, 'status' => 'published', 'source_url' => 'https://souvenirpernikahan.web.id/produk/contoh-produk']);
        $product->websites()->attach($website);
        return [$website, $product];
    }

    private function fakeGithub(bool $conflict = false): void
    {
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($conflict) {
            $url = $request->url();
            if ($request->method() === 'PUT') {
                if ($conflict && str_contains($url, 'saka-product-edits.json')) return Http::response([], 409);
                return Http::response(['commit' => ['sha' => 'commit'], 'content' => ['sha' => 'new-sha']]);
            }
            $content = str_contains($url, 'saka-product-edits.json') ? '{"version":1,"products":{}}'
                : (str_contains($url, 'saka-deleted-products.json') ? '{"version":1,"slugs":[]}' : 'sample');
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode($content)]);
        });
    }
}

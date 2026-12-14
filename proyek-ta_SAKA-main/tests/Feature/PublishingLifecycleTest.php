<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Product;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublishingLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_changes_are_reflected_in_the_website_catalog_api(): void
    {
        $this->mock(\App\Support\SouvenirContentCreate::class, fn ($mock) => $mock->shouldReceive('publish')->twice()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirProductEdit::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirProductDeletion::class, fn ($mock) => $mock->shouldReceive('publish')->twice()->andReturn('mock-commit'));
        $this->mock(\App\Support\SouvenirArticleEdit::class, fn ($mock) => $mock->shouldReceive('publish')->once()->andReturn('mock-commit'));
        config(['app.env' => 'local', 'filesystems.default' => 'private-test', 'filesystems.disks.private-test' => [
            'driver' => 'local', 'root' => storage_path('app/private'), 'url' => 'https://private.example.test',
        ]]);
        Storage::fake('public');
        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin);

        $site = [
            'name' => 'Souvenir Pernikahan', 'slug' => 'souvenir-pernikahan',
            'domain' => 'souvenirpernikahan.web.id', 'is_active' => true,
        ];
        $this->get(route('websites.create'))->assertOk();
        $this->post(route('websites.store'), $site)->assertSessionHasNoErrors()->assertRedirect(route('websites.index'));
        $website = Website::where('slug', $site['slug'])->firstOrFail();
        $this->get(route('websites.index'))->assertOk()->assertSee($site['domain']);
        $this->get(route('websites.edit', $website))->assertOk()->assertSee($site['name']);
        $headers = ['X-Site-Key' => $website->api_key];
        $productsUrl = '/api/v1/sites/souvenir-pernikahan/products';
        $articlesUrl = '/api/v1/sites/souvenir-pernikahan/articles';
        $preview = ['site' => $website->slug];

        $product = [
            'name' => 'Souvenir awal', 'price' => 10000, 'price_max' => 15000,
            'public_price' => 20000, 'public_price_max' => 25000,
            'description' => 'Deskripsi awal', 'status' => 'published', 'website_ids' => [$website->id],
            'cover_image' => $this->cover('produk-awal.png'),
        ];
        $this->get(route('products.create'))->assertOk()->assertSee($site['name']);
        $this->post(route('products.store'), $product)->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $createdProduct = Product::where('slug', 'souvenir-awal')->firstOrFail();
        Storage::disk('public')->assertExists($createdProduct->cover_image);
        $createdProduct->update(['public_price_label' => 'Rp20.000 – Rp25.000 / pcs']);
        $this->get(route('products.index'))->assertOk()
            ->assertSee($product['name'])->assertSee('Rp20.000 – Rp25.000 / pcs')
            ->assertDontSee('Rp10.000')->assertDontSee('Rp15.000');
        $this->get(route('products.edit', $createdProduct))->assertOk()->assertSee($product['description']);
        $this->getJson($productsUrl, $headers)->assertOk()
            ->assertJsonPath('data.0.name', 'Souvenir awal')
            ->assertJsonPath('data.0.price', 20000)
            ->assertJsonPath('data.0.price_max', 25000)
            ->assertJsonMissingPath('data.0.internal_price')
            ->assertJsonPath('data.0.cover_image_url', asset('storage/'.$createdProduct->cover_image));
        $product['name'] = 'Souvenir baru';
        $product['public_price'] = 21000;
        $product['cover_image'] = $this->cover('produk-baru.png');
        $this->put(route('products.update', $createdProduct), $product)->assertSessionHasNoErrors()->assertRedirect(route('products.index'));
        $updatedProduct = $createdProduct->fresh();
        $this->assertNull($updatedProduct->public_price_label);
        $this->assertNotSame($createdProduct->cover_image, $updatedProduct->cover_image);
        Storage::disk('public')->assertExists($updatedProduct->cover_image);
        $this->get(route('products.index', ['website' => $website->id]))->assertOk()
            ->assertSee('Rp21.000')->assertDontSee('Rp20.000')->assertDontSee('Rp10.000');
        $this->getJson($productsUrl, $headers)->assertOk()
            ->assertJsonPath('data.0.name', 'Souvenir baru')
            ->assertJsonPath('data.0.slug', 'souvenir-awal')
            ->assertJsonPath('data.0.cover_image_url', asset('storage/'.$updatedProduct->cover_image));
        $this->get(route('sites.preview', $preview + ['type' => 'produk', 'slug' => $createdProduct->slug]))
            ->assertOk()->assertSee(asset('storage/'.$updatedProduct->cover_image))
            ->assertSee('Rp21.000');
        $this->from(route('products.index'))->delete(route('products.destroy', $createdProduct))->assertRedirect(route('products.index'));
        $this->getJson($productsUrl, $headers)->assertOk()->assertJsonCount(0, 'data');

        $article = [
            'title' => 'Artikel awal', 'content' => 'Isi awal',
            'status' => 'published', 'website_ids' => [$website->id],
            'cover_image' => $this->cover('artikel-awal.png'),
        ];
        $this->get(route('articles.create'))->assertOk()->assertSee($site['name']);
        $this->post(route('articles.store'), $article)->assertSessionHasNoErrors()->assertRedirect(route('articles.index'));
        $createdArticle = Article::where('slug', 'artikel-awal')->firstOrFail();
        Storage::disk('public')->assertExists($createdArticle->cover_image);
        $this->get(route('articles.index'))->assertOk()->assertSee($article['title']);
        $this->get(route('articles.edit', $createdArticle))->assertOk()->assertSee($article['content']);
        $this->getJson($articlesUrl, $headers)->assertOk()
            ->assertJsonPath('data.0.content', 'Isi awal')
            ->assertJsonPath('data.0.cover_image_url', asset('storage/'.$createdArticle->cover_image));
        $article['content'] = 'Isi diperbarui';
        unset($article['cover_image']);
        $this->put(route('articles.update', $createdArticle), $article)->assertSessionHasNoErrors()->assertRedirect(route('articles.index'));
        $this->getJson($articlesUrl, $headers)->assertOk()
            ->assertJsonPath('data.0.content', 'Isi diperbarui')
            ->assertJsonPath('data.0.cover_image_url', asset('storage/'.$createdArticle->cover_image));
        $this->get(route('sites.preview', $preview + ['type' => 'artikel', 'slug' => $createdArticle->slug]))
            ->assertOk()->assertSee(asset('storage/'.$createdArticle->cover_image));
        $this->from(route('articles.index'))->delete(route('articles.destroy', $createdArticle))->assertRedirect(route('articles.index'));
        $this->getJson($articlesUrl, $headers)->assertOk()->assertJsonCount(0, 'data');

        $site['name'] = 'Souvenir Pernikahan Edit';
        $this->put(route('websites.update', $website), $site)->assertSessionHasNoErrors()->assertRedirect(route('websites.index'));
        $this->getJson($productsUrl, $headers)->assertOk()->assertJsonPath('website.name', $site['name']);

        $this->from(route('websites.index'))->delete(route('websites.destroy', $website))->assertRedirect(route('websites.index'));
        $this->getJson($productsUrl, $headers)->assertNotFound();
    }

    public function test_admin_without_price_permissions_cannot_read_or_change_internal_price_in_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $site = Website::create([
            'name' => 'Website',
            'slug' => 'website',
            'domain' => 'website.test',
            'api_key' => 'website-key',
            'is_active' => true,
        ]);
        $site->admins()->attach($admin, [
            'permissions' => json_encode(['view_website', 'read_catalog', 'update_product'], JSON_THROW_ON_ERROR),
        ]);
        $product = Product::create([
            'name' => 'Produk Rahasia',
            'slug' => 'produk-rahasia',
            'price' => 912345,
            'public_price' => 12345,
            'status' => 'draft',
        ]);
        $site->products()->attach($product);
        $this->actingAs($admin);

        $this->get(route('products.index', ['website' => $site->id]))
            ->assertOk()
            ->assertSee('Rp12.345')
            ->assertDontSee('Rp912.345');
        $this->get(route('products.edit', ['product' => $product, 'website' => $site->id]))
            ->assertOk()
            ->assertSee('Akses untuk melihat atau mengubah harga belum diberikan.')
            ->assertDontSee('name="price"', false)
            ->assertDontSee('912345');

        $this->put(route('products.update', $product), [
            'name' => $product->name,
            'category' => null,
            'description' => null,
            'status' => 'draft',
            'website_ids' => [$site->id],
            'price' => 1,
        ])->assertSessionHasErrors('price');

        $this->assertSame('912345.00', $product->fresh()->price);

        $product->update(['public_price' => null]);
        $catalog = route('products.index', ['website' => $site->id]);
        $this->get($catalog)->assertOk()->assertSee('Harga belum ditampilkan')->assertDontSee('Rp912.345');
        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get($catalog)->assertOk()
            ->assertSeeInOrder(['Rp912.345', 'Harga internal']);
    }

    private function cover(string $name): UploadedFile
    {
        $pixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jMioAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $pixel);
    }
}

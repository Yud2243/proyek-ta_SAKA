<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoodieBagManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_view_uses_source_order_and_keeps_event_promosi_in_all_products(): void
    {
        $site = $this->site();
        $event = $site->products()->create([
            'name' => 'Event & Promosi', 'slug' => 'event-promosi', 'price' => 50, 'public_price' => 60000,
            'source_url' => 'https://goodiebag.web.id/produk/event-promosi', 'status' => 'published',
        ]);
        $spunbond = $site->products()->create([
            'name' => 'Spunbond Pameran', 'slug' => 'goodie-bag-spunbond-promosi-event', 'price' => 4000,
            'source_url' => 'https://goodiebag.web.id/produk/goodie-bag-spunbond-promosi-event', 'status' => 'published',
        ], ['catalog_position' => 2]);
        $site->products()->create([
            'name' => 'Tas Kanvas', 'slug' => 'tas-kanvas', 'price' => 10000, 'status' => 'published',
        ], ['catalog_position' => 1]);

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $params = ['website' => $site->id];
        $this->get(route('products.index', $params))->assertOk()
            ->assertSeeInOrder(['Tas Kanvas', 'Spunbond Pameran'])
            ->assertSee($spunbond->source_url)
            ->assertSee(route('products.edit', ['product' => $spunbond] + $params))
            ->assertDontSee($event->name)->assertDontSee('Rp4.000')->assertDontSee('Rp60.000');
        $this->get(route('products.index', $params + ['show' => 'all']))->assertOk()
            ->assertSee('Spunbond Pameran')->assertDontSee($event->name);
        $this->get(route('products.index'))->assertOk()
            ->assertSee($event->name)->assertSee('Rp60.000');

        $site->products()->updateExistingPivot($spunbond->id, ['catalog_position' => null]);
        $site->products()->updateExistingPivot($site->products()->where('products.slug', 'tas-kanvas')->firstOrFail()->id, ['catalog_position' => null]);
        $this->get(route('products.index', $params))->assertOk()
            ->assertSee('Katalog website belum dimuat ke SAKA.')->assertDontSee($event->name);
    }

    public function test_newly_published_product_appears_in_the_scoped_catalog(): void
    {
        $site = $this->site();
        $site->repository()->create(['owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main', 'product_directory' => 'produk', 'article_directory' => 'blog']);
        $site->products()->create(['name' => 'Produk awal', 'slug' => 'produk-awal', 'status' => 'published'], ['catalog_position' => 23]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        config(['services.github.site_tokens' => [$site->domain => 'goodie-test-token']]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            if ($request->method() === 'PUT') {
                return Http::response(['commit' => ['sha' => 'new-product-commit']]);
            }
            if (str_contains($request->url(), '/contents/produk/')) {
                return Http::response([], 404);
            }
            return Http::response(['type' => 'file', 'sha' => 'old-sha', 'content' => base64_encode('{"version":1,"products":{},"articles":{}}')]);
        });
        $params = ['website' => $site->id];
        $this->post(route('products.store', $params), [
            'name' => 'Goodie Bag Baru', 'price' => 12000, 'public_price' => 30000, 'status' => 'published',
        ])->assertSessionHasNoErrors()->assertRedirect(route('products.index', $params));
        $product = $site->products()->where('products.slug', 'goodie-bag-baru')->sole();
        $this->assertDatabaseHas('product_website', ['product_id' => $product->id, 'website_id' => $site->id, 'catalog_position' => 24]);
        $this->get(route('products.index', $params))->assertOk()->assertSeeInOrder(['Produk awal', 'Goodie Bag Baru']);
    }

    public function test_service_drafts_are_local_and_publishing_only_edits_the_service_page(): void
    {
        $site = $this->site();
        $site->repository()->create([
            'owner' => 'Devaliana04', 'repository' => 'goodebag-custom', 'branch' => 'main',
            'product_directory' => 'produk', 'article_directory' => 'blog',
        ]);
        config(['services.github.site_tokens' => ['goodiebag.web.id' => 'test-token']]);
        $event = $site->products()->create([
            'name' => 'Event & Promosi', 'slug' => 'event-promosi', 'price' => 50, 'public_price' => 60000,
        ]);
        $existing = '<div id="katalog-layanan"><div id="event"><a href="/produk/event-promosi">Event</a></div></div>';
        $html = '<main>'.$existing.'<div>Kontak</div></main>';
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$html) {
            $this->assertStringContainsString('/Devaliana04/goodebag-custom/contents/layanan.html', $request->url());
            if ($request->method() === 'PUT') {
                $this->assertSame('service-page-sha', $request['sha']);
                $html = base64_decode($request['content']);

                return Http::response(['commit' => ['sha' => 'service-commit']]);
            }

            return Http::response(['type' => 'file', 'sha' => 'service-page-sha', 'content' => base64_encode($html)]);
        });

        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $params = ['site' => $site];
        $list = route('sites.services.index', $params);
        $this->get(route('sites.services.create', $params))->assertOk()->assertSee('Tambah layanan');
        $form = ['name' => 'Layanan & Custom', 'description' => 'Konsultasi bahan', 'status' => 'draft', 'public_price' => 60000];
        $this->post(route('sites.services.store', $params), $form)->assertSessionHasNoErrors()->assertRedirect($list);
        Http::assertNothingSent();
        $service = $site->services()->sole();
        $edit = $params + ['service' => $service];
        $this->get(route('sites.services.edit', $edit))->assertOk()->assertSee($service->name);

        $this->put(route('sites.services.update', $edit), array_replace($form, ['status' => 'published']))
            ->assertSessionHasNoErrors()->assertRedirect($list);
        $this->assertSame('published', $service->refresh()->status);
        $this->assertStringContainsString('Layanan &amp; Custom', $html);
        $this->assertStringContainsString('layanan-saka-'.$service->slug, $html);
        $this->assertStringContainsString('<a href="/produk/event-promosi">Event</a>', $html);
        $this->assertStringNotContainsString('60000', $html);
        $this->assertSame('60000.00', $event->refresh()->public_price);

        $this->put(route('sites.services.update', $edit), $form)->assertSessionHasNoErrors()->assertRedirect($list);
        $this->assertSame('draft', $service->refresh()->status);
        $this->assertStringNotContainsString('layanan-saka-'.$service->slug, $html);
        $this->assertStringContainsString('<a href="/produk/event-promosi">Event</a>', $html);
    }

    private function site(): Website
    {
        return Website::create([
            'name' => 'Goodie Bag', 'slug' => 'goodie-bag', 'domain' => 'goodiebag.web.id',
            'api_key' => 'test', 'is_active' => true,
        ]);
    }
}

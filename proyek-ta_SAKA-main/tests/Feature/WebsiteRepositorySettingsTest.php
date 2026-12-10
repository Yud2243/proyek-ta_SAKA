<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebsiteRepositorySettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_save_repository_configuration_and_field_mapping_from_website_form(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($superAdmin);

        $this->post(route('websites.store'), $this->websiteData([
            'owner' => 'saka-org',
            'repository' => 'souvenir-site',
            'branch' => 'release/2026',
            'product_directory' => 'src/data/products',
            'article_directory' => 'src/content/articles',
            'image_directory' => 'public/images',
            'field_mapping' => [
                'name' => 'display.title',
                'price' => 'pricing.internal',
                'image' => 'media.cover',
            ],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('websites.index'));

        $website = Website::where('slug', 'souvenir-site-cms')->firstOrFail();
        $repository = $website->repository;
        $this->assertSame('saka-org', $repository->owner);
        $this->assertSame('release/2026', $repository->branch);
        $this->assertSame('public/images', $repository->image_directory);
        $this->assertSame([
            'name' => 'display.title',
            'price' => 'pricing.internal',
            'image' => 'media.cover',
        ], $repository->field_mapping);

        $this->get(route('websites.edit', $website))
            ->assertOk()
            ->assertSee('repository_enabled')
            ->assertSee('display.title')
            ->assertSee('public/images')
            ->assertDontSee('GITHUB_TOKEN');
    }

    public function test_website_form_rejects_invalid_repository_paths_and_unknown_mapping_fields(): void
    {
        $superAdmin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($superAdmin);

        $this->from(route('websites.create'))
            ->post(route('websites.store'), $this->websiteData([
                'product_directory' => '../outside',
            ]))
            ->assertSessionHasErrors('repository.product_directory');

        $this->post(route('websites.store'), $this->websiteData([
            'field_mapping' => ['unknown' => 'product.title'],
        ]))->assertStatus(422);

        $this->assertDatabaseCount('websites', 0);
    }

    private function websiteData(array $repository): array
    {
        return [
            'name' => 'Souvenir Site',
            'slug' => 'souvenir-site-cms',
            'domain' => 'souvenir-site.test',
            'is_active' => '1',
            'repository_enabled' => '1',
            'repository' => [
                'owner' => 'saka-org',
                'repository' => 'souvenir-site',
                'branch' => 'main',
                'product_directory' => 'products',
                'article_directory' => 'articles',
                'image_directory' => 'images',
                'field_mapping' => [],
                ...$repository,
            ],
        ];
    }
}

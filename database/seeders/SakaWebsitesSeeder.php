<?php

namespace Database\Seeders;

use App\Models\Website;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class SakaWebsitesSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || config('database.default') !== 'mysql'
            || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            || config('database.connections.mysql.url')) {
            throw new RuntimeException('Pendaftaran hanya tersedia untuk MySQL lokal.');
        }

        $sites = [
            ['Hampers Lebaran', 'hampers-lebaran', 'hamperslebaran.biz.id'],
            ['Souvenir Pernikahan', 'souvenir-pernikahan', 'souvenirpernikahan.web.id'],
            ['Souvenir Wisuda', 'souvenir-wisuda', 'souvenirwisuda.web.id'],
            ['Parcel Lebaran', 'parcel-lebaran', 'parcellebaran.web.id'],
            ['Goodie Bag', 'goodie-bag', 'goodiebag.web.id'],
            ['Souvenir Lebaran', 'souvenir-lebaran', 'souvenirlebaran.web.id'],
            ['Totebag', 'totebag', 'totebag.my.id'],
        ];

        foreach ($sites as [$name, $slug, $domain]) {
            if (Website::where('domain', $domain)->exists()) {
                continue;
            }

            if (Website::where('slug', $slug)->exists()) {
                $this->command?->warn("Slug {$slug} sudah dipakai; {$domain} dilewati.");
                continue;
            }

            Website::create([
                'name' => $name,
                'slug' => $slug,
                'domain' => $domain,
                'api_key' => Str::random(48),
                'is_active' => true,
            ]);
        }

        $website = Website::where('domain', 'souvenirpernikahan.web.id')->first();
        if ($website && ! $website->repository()->exists()) {
            $website->repository()->create([
                'owner' => 'Yud2243',
                'repository' => 'souvenir-pernikahan',
                'branch' => 'main',
                'product_directory' => 'produk',
                'article_directory' => 'blog',
            ]);
        }

        $website = Website::where('domain', 'hamperslebaran.biz.id')->first();
        if ($website && ! $website->repository()->exists()) {
            $website->repository()->create([
                'owner' => 'laudyaregina32-art',
                'repository' => 'hampers-lebaran',
                'branch' => 'main',
                'product_directory' => 'paket',
                'article_directory' => 'blog',
            ]);
        }
    }
}

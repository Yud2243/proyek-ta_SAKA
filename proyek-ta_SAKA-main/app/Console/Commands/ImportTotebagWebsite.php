<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Website;
use App\Models\WebsiteRepository;
use App\Support\GitHubContentClient;
use App\Support\WebsiteArticleSync;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class ImportTotebagWebsite extends Command
{
    protected $signature = 'saka:import-totebag';

    protected $description = 'Hubungkan repositori Totebag dan isi katalog serta artikel publik yang belum ada';

    private const DOMAIN = 'totebag.my.id';
    private const ORIGIN = 'https://www.totebag.my.id';
    private const REPOSITORY = [
        'owner' => 'Akbar-website', 'repository' => 'totebag', 'branch' => 'main',
        'product_directory' => 'produk', 'article_directory' => 'blog', 'image_directory' => 'assets/img',
    ];

    public function handle(GitHubContentClient $github, WebsiteArticleSync $articles): int
    {
        try {
            $site = Website::where('domain', self::DOMAIN)->where('is_active', true)->first();
            if (! $site) {
                throw new DomainException('Website Totebag aktif belum terdaftar di SAKA.');
            }
            $repo = new WebsiteRepository(self::REPOSITORY);
            $repo->setRelation('website', $site);
            if (! $github->tokenFor($repo)) {
                throw new DomainException('Isi token GitHub Totebag di konfigurasi SAKA.');
            }
            $sitemap = $github->readFile($repo, 'sitemap.xml')['content'] ?? '';
            if (! str_contains($sitemap, '<loc>'.self::ORIGIN.'/produk</loc>')) {
                throw new DomainException('Sitemap repo tidak menunjuk ke katalog Totebag.');
            }
            $items = $this->publicCatalog();
            DB::transaction(function () use ($site) {
                $locked = Website::query()->lockForUpdate()->findOrFail($site->id);
                $current = $locked->repository()->firstOrCreate([], self::REPOSITORY);
                if (strcasecmp($current->owner, self::REPOSITORY['owner']) !== 0
                    || strcasecmp($current->repository, self::REPOSITORY['repository']) !== 0
                    || $current->branch !== self::REPOSITORY['branch']) {
                    throw new DomainException('Totebag sudah ditautkan ke repo lain. Periksa pengaturan repository.');
                }
            });
            $this->info('Repositori Totebag terverifikasi. Mengambil katalog dan gambar.');
            $covers = [];
            $imported = 0;
            foreach ($items as $item) {
                $image = is_string($item['img'] ?? null) ? $item['img'] : '';
                if (! array_key_exists($image, $covers)) {
                    $covers[$image] = $this->cover($image);
                }
                $imported += (int) $this->storeProduct($site, $item, $covers[$image] ?? null);
            }
            $result = $articles->sync($site->load('repository'), backfill: true);
            $this->info("Totebag mengimpor {$imported} produk dan {$result['imported']} artikel baru.");

            return self::SUCCESS;
        } catch (DomainException | ConnectionException $error) {
            $this->error($error instanceof DomainException ? $error->getMessage() : 'Website Totebag belum dapat dihubungi.');

            return self::FAILURE;
        }
    }

    private function publicCatalog(): array
    {
        $client = Http::connectTimeout(4)->timeout(12)->withoutRedirecting();
        $script = $client->get(self::ORIGIN.'/assets/js/catalog-data.js');
        $sitemap = $client->get(self::ORIGIN.'/sitemap.xml');
        if (! $script->ok() || ! $sitemap->ok()
            || ! preg_match('~^window\.TOTEBAG_CATALOG\s*=\s*(\[[\s\S]*?^\s*\]);~m', $script->body(), $match)) {
            throw new DomainException('Katalog publik Totebag belum dapat dibaca.');
        }
        $items = json_decode($match[1], true);
        preg_match_all('~<loc>'.preg_quote(self::ORIGIN, '~').'/produk/([a-z0-9]+(?:-[a-z0-9]+)*)</loc>~', $sitemap->body(), $links);
        $slugs = array_fill_keys($links[1], true);
        if (! is_array($items) || ! array_is_list($items) || $slugs === []) {
            throw new DomainException('Format katalog publik Totebag tidak valid.');
        }

        $items = array_filter($items, fn ($item) => is_array($item) && is_string($item['id'] ?? null)
            && isset($slugs[$item['id']]) && is_string($item['name'] ?? null) && trim($item['name']) !== '');
        if ($items === []) {
            throw new DomainException('Katalog Totebag tidak memiliki produk yang cocok dengan sitemap.');
        }

        return $items;
    }

    private function cover(string $path): ?string
    {
        if (! preg_match('~^/?assets/img/([a-z0-9_/-]+\.(?:jpg|jpeg|png|webp))$~iD', $path)) {
            return null;
        }
        try {
            $response = Http::connectTimeout(4)->timeout(10)->withoutRedirecting()->get(self::ORIGIN.'/'.ltrim($path, '/'));
        } catch (ConnectionException) {
            return null;
        }
        $image = $response->body();
        if (! $response->ok() || $image === '' || strlen($image) > 5 * 1024 * 1024) {
            return null;
        }
        $extension = match (@getimagesizefromstring($image)['mime'] ?? null) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', default => null,
        };
        if (! $extension) {
            return null;
        }
        $file = 'imports/totebag/'.hash('sha256', $image).'.'.$extension;
        $disk = Storage::disk('public');

        return $disk->exists($file) || $disk->put($file, $image) ? $file : null;
    }

    private function storeProduct(Website $site, array $item, ?string $cover): bool
    {
        return DB::transaction(function () use ($site, $item, $cover) {
            $site = Website::query()->lockForUpdate()->findOrFail($site->id);
            $slug = $item['id'];
            $url = '/produk/'.$slug;
            $sources = [];
            foreach ([self::ORIGIN, 'https://'.self::DOMAIN] as $origin) {
                array_push($sources, $origin.$url, $origin.$url.'.html', $origin.$url.'/');
            }
            $existing = $site->products()->where(fn ($query) => $query->whereIn('source_url', $sources)
                ->orWhere(fn ($local) => $local->whereNull('source_url')->where('slug', $slug)))->first();
            if ($existing) {
                if ($cover && ! $existing->cover_image && $existing->source_url) {
                    $existing->update(['cover_image' => $cover]);
                }

                return false;
            }
            $localSlug = $slug;
            for ($suffix = 2; Product::where('slug', $localSlug)->exists(); $suffix++) {
                $localSlug = $slug.'-'.$suffix;
            }
            $site->products()->create([
                'slug' => $localSlug, 'name' => mb_substr(trim($item['name']), 0, 180),
                'category' => is_string($item['category'] ?? null) ? mb_substr($item['category'], 0, 100) : null,
                'description' => is_string($item['desc'] ?? null) ? $item['desc'] : null,
                'cover_image' => $cover, 'source_url' => self::ORIGIN.$url, 'status' => 'published',
            ]);

            return true;
        });
    }
}

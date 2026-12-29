<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\GitHubContentClient;
use App\Support\PublicArticlePage;
use DOMDocument;
use DOMXPath;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImportOtherWebsites extends Command
{
    protected $signature = 'saka:import-lain {site : goodiebag, wisuda, atau lebaran} {--apply : Simpan ke database lokal} {--catalog : Cocokkan katalog publik Goodie Bag}';
    protected $description = 'Impor salinan konten Goodie Bag, Souvenir Wisuda, atau Souvenir Lebaran';

    public function handle(GitHubContentClient $github): int
    {
        $sites = [
            'goodiebag' => ['dir' => 'goodebag-custom', 'domain' => 'goodiebag.web.id', 'owner' => 'Devaliana04', 'repo' => 'goodebag-custom', 'branch' => 'main', 'products' => 'produk', 'images' => 'assets/images'],
            'wisuda' => ['dir' => 'souvenir-wisudaa', 'domain' => 'souvenirwisuda.web.id', 'owner' => 'napis115', 'repo' => 'souvenir-wisudaa', 'branch' => 'master', 'products' => 'paket', 'images' => 'assets/img'],
            'lebaran' => ['dir' => 'website-lebaran', 'domain' => 'souvenirlebaran.web.id', 'owner' => 'samidgtg101', 'repo' => 'website-lebaran', 'branch' => 'main', 'products' => 'paket', 'images' => 'assets/img'],
        ];
        $key = $this->argument('site');
        if (! isset($sites[$key])) {
            $this->error('Pilih goodiebag, wisuda, atau lebaran.');
            return self::FAILURE;
        }
        $site = $sites[$key];
        $root = base_path('integrations/'.$site['dir']);
        $records = ['products' => [], 'articles' => []];
        $skipped = [];
        $disk = Storage::disk('public');
        $newFiles = [];
        $catalogOnly = (bool) $this->option('catalog');
        try {
            if ($catalogOnly) {
                if ($key !== 'goodiebag') {
                    throw new RuntimeException('Sinkronisasi urutan katalog tersedia untuk Goodie Bag.');
                }
                $records['products'] = $this->readGoodieBagCatalog($github, $site, $root);
            }
            $directories = $catalogOnly ? [] : [$site['products'] => 'products', 'blog' => 'articles'];
            foreach ($directories as $folder => $type) {
                $files = glob($root.'/'.$folder.'/*.html');
                if (! $files) {
                    throw new RuntimeException("Folder {$folder} tidak ditemukan atau kosong.");
                }
                foreach ($files as $file) {
                    if (in_array(basename($file), ['index.html', 'blog.html'], true)) {
                        $skipped[] = $folder.'/'.basename($file).': Halaman daftar.';
                        continue;
                    }
                    try {
                        $records[$type][] = $this->parsePage($root, $folder, $file, $type, $site, $key);
                    } catch (RuntimeException $e) {
                        $skipped[] = $folder.'/'.basename($file).': '.$e->getMessage();
                    }
                }
            }
            $this->info(count($records['products']).' produk dan '.count($records['articles']).' artikel terbaca; '.count($skipped).' halaman dilewati.');
            foreach ($skipped as $message) {
                $this->line($message);
            }
            if (! $this->option('apply')) {
                return self::SUCCESS;
            }
            $db = DB::connection();
            if (! app()->environment('local') || $db->getDriverName() !== 'mysql'
                || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true) || $db->getConfig('url')) {
                throw new RuntimeException('Impor hanya tersedia untuk MySQL lokal.');
            }
            $counts = $db->transaction(function () use ($site, $key, $records, $disk, $catalogOnly, &$newFiles) {
                $website = Website::where('domain', $site['domain'])->lockForUpdate()->firstOrFail();
                $website->repository()->firstOrCreate([], ['owner' => $site['owner'], 'repository' => $site['repo'], 'branch' => $site['branch'], 'product_directory' => $site['products'], 'article_directory' => 'blog', 'image_directory' => $site['images']]);
                $counts = ['products' => 0, 'articles' => 0, 'duplicate' => 0];
                $existingCatalogProducts = collect();
                if ($catalogOnly) {
                            DB::table('product_website')->where('website_id', $website->id)->update(['catalog_position' => null]);
                    $existingCatalogProducts = $website->products()->get()->keyBy(
                        fn ($product) => $this->catalogSlug((string) $product->source_url, $site['domain'])
                    );
                }
                foreach ($records as $type => $items) {
                    $model = $website->{$type}()->getRelated();
                    foreach ($items as $item) {
                        $data = $item['data'];
                        if ($catalogOnly && ($existing = $existingCatalogProducts->get($data['slug']))) {
                            $website->products()->updateExistingPivot($existing->id, ['catalog_position' => $item['position']]);
                            $counts['duplicate']++;
                            continue;
                        }
                        if ($model->newQuery()->where('source_url', $data['source_url'])->exists()) {
                            if ($catalogOnly) {
                                throw new RuntimeException('Alamat produk sudah tercatat di luar website Goodie Bag.');
                            }
                            $counts['duplicate']++;
                            continue;
                        }
                        if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
                            $data['slug'] = $key.'-'.$data['slug'];
                            if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
                                if ($catalogOnly) {
                                    throw new RuntimeException('Nama URL produk di SAKA sudah digunakan.');
                                }
                                $counts['duplicate']++;
                                continue;
                            }
                        }
                        if ($item['cover']) {
                            $path = 'imports/'.$key.'/'.hash_file('sha256', $item['cover']).'.'.strtolower(pathinfo($item['cover'], PATHINFO_EXTENSION));
                            if (! $disk->exists($path)) {
                                $newFiles[] = $path;
                                if (! $disk->putFileAs(dirname($path), new File($item['cover']), basename($path))) {
                                    throw new RuntimeException('Gagal menyalin foto.');
                                }
                            }
                            $data['cover_image'] = $path;
                        }
                        $website->{$type}()->create($data, $catalogOnly ? ['catalog_position' => $item['position']] : []);
                        $counts[$type]++;
                    }
                }
                return $counts;
            });
            $this->info($catalogOnly
                ? count($records['products'])." kartu dicocokkan. {$counts['products']} produk baru, {$counts['duplicate']} produk lama."
                : "Tersimpan: {$counts['products']} produk, {$counts['articles']} artikel; {$counts['duplicate']} duplikat dilewati.");
            return self::SUCCESS;
        } catch (Throwable $e) {
            if ($newFiles) {
                $disk->delete($newFiles);
            }
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    private function readGoodieBagCatalog(GitHubContentClient $github, array $site, string $root): array
    {
        $website = Website::where('domain', $site['domain'])->firstOrFail();
        $repo = $website->repository;
        if (! $repo || strcasecmp($repo->owner, $site['owner']) !== 0
            || strcasecmp($repo->repository, $site['repo']) !== 0 || $repo->branch !== $site['branch']) {
            throw new RuntimeException('Repository Goodie Bag belum dikonfigurasi dengan benar.');
        }
        $index = $github->readFile($repo, 'produk/index.html');
        if (! $index) {
            throw new RuntimeException('Katalog Goodie Bag tidak ditemukan di GitHub.');
        }
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$index['content'], LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $cards = $xpath->query('//main//article[contains(concat(" ", normalize-space(@class), " "), " package-card ")]');
        if (! $cards->length) {
            throw new RuntimeException('Kartu katalog Goodie Bag tidak ditemukan.');
        }
        $existing = $website->products()->pluck('products.source_url')->map(
            fn ($url) => $this->catalogSlug((string) $url, $site['domain'])
        );
        $records = [];
        foreach ($cards as $card) {
            $slug = null;
            foreach ($xpath->query('.//a[@href]/@href', $card) as $href) {
                $slug = $this->catalogSlug($href->value, $site['domain']);
                if ($slug) {
                    break;
                }
            }
            if (! $slug || isset($records[$slug])) {
                throw new RuntimeException('Ada kartu katalog tanpa tautan produk yang unik.');
            }
            $path = 'produk/'.$slug.'.html';
            $sourceUrl = 'https://'.$site['domain'].'/produk/'.$slug;
            $record = ['data' => ['slug' => $slug, 'source_url' => $sourceUrl], 'cover' => null];
            if (! $existing->contains($slug)) {
                $page = $github->readFile($repo, $path);
                if (! $page) {
                    throw new RuntimeException("Halaman {$path} tidak ditemukan.");
                }
                $record = $this->parsePage($root, 'produk', $path, 'products', $site, 'goodiebag', $page['content']);
                if ($this->catalogSlug($record['data']['source_url'], $site['domain']) !== $slug) {
                    throw new RuntimeException("Alamat kanonis {$path} merujuk ke produk yang berbeda.");
                }
                $record['data']['source_url'] = $sourceUrl;
            }
            $record['position'] = count($records) + 1;
            $records[$slug] = $record;
        }

        return array_values($records);
    }

    private function catalogSlug(string $url, string $domain): ?string
    {
        $parts = parse_url($url) ?: [];
        if (isset($parts['host']) && ! in_array(strtolower($parts['host']), [$domain, 'www.'.$domain], true)) {
            return null;
        }

        return preg_match('~^/produk/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D', $parts['path'] ?? '', $matches)
            && ! in_array($matches[1], ['index', 'produk'], true) ? $matches[1] : null;
    }

    private function parsePage(string $root, string $folder, string $file, string $type, array $site, string $key, ?string $catalogHtml = null): array
    {
        $slug = pathinfo($file, PATHINFO_FILENAME);
        $html = $catalogHtml ?? file_get_contents($file);
        if ($html === false || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new RuntimeException('Nama halaman tidak valid.');
        }
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $first = static fn (string $query): string => trim(preg_replace('/\s+/u', ' ', $xpath->evaluate("string(({$query})[1])")) ?? '');
        if ($xpath->query('//meta[translate(@http-equiv,"REFSH","refsh")="refresh"]')->length) {
            throw new RuntimeException('Halaman pengalihan.');
        }
        $title = $first('//main//h1');
        if ($title === '') {
            throw new RuntimeException('Judul tidak ditemukan.');
        }
        $description = $first('//meta[@name="description"]/@content');
        $cover = $this->localCover($root, $first('//meta[@property="og:image"]/@content'));
        if ($key === 'wisuda') {
            $cover = $this->localCover($root, $first('//main//img/@src')) ?? $cover;
        } elseif ($key === 'lebaran' && $type === 'articles' && ! $cover) {
            $cover = $this->lebaranArticleCover($root, $folder, $slug);
        }
        $canonical = $first('//link[@rel="canonical"]/@href');
        $canonicalHost = parse_url($canonical, PHP_URL_HOST);
        if ($type === 'products' && $key === 'goodiebag' && rtrim((string) parse_url($canonical, PHP_URL_PATH), '/') === '/produk') {
            throw new RuntimeException('Halaman daftar.');
        }
        $source = in_array(strtolower((string) $canonicalHost), [$site['domain'], 'www.'.$site['domain']], true) ? $canonical : 'https://'.$site['domain'].'/'.$folder.'/'.$slug;
        $data = ['slug' => $slug, 'source_url' => $source, 'status' => 'published'];
        if ($type === 'products') {
            $priceText = $first('//*[contains(concat(" ",normalize-space(@class)," ")," price ")]');
            $price = preg_match('/Rp\s*([0-9]+(?:\.[0-9]{3})*)/iu', $priceText, $match) ? (int) str_replace('.', '', $match[1]) : null;
            if ($price === null) {
                foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
                    $price = $this->productPrice(json_decode($script->textContent, true));
                    if ($price !== null) break;
                }
            }
            if (($price === null || $price <= 0) && $catalogHtml === null) {
                throw new RuntimeException('Harga belum jelas.');
            }
            $data += ['name' => $title, 'price' => $price ?? 0, 'description' => $description];
        } else {
            $query = match ($key) {
                'goodiebag' => '//main//*[contains(concat(" ",normalize-space(@class)," ")," content-body ") or contains(concat(" ",normalize-space(@class)," ")," article-content ")]',
                'lebaran' => '//main//article[contains(concat(" ",normalize-space(@class)," ")," lb-article-body ")]',
                'wisuda' => '//main//article[contains(concat(" ",normalize-space(@class)," ")," prose ")]',
            };
            $body = $xpath->query($query)->item(0);
            if (! $body && $key === 'lebaran') {
                $body = PublicArticlePage::lebaranDocumentBody($xpath);
            }
            if (! $body) throw new RuntimeException('Isi artikel tidak ditemukan.');
            $lines = [];
            foreach ($xpath->query('.//h2[not(ancestor::nav)] | .//h3[not(ancestor::nav)] | .//h4[not(ancestor::nav)] | .//p[not(ancestor::li or ancestor::tr or ancestor::nav)] | .//li[not(descendant::li) and not(ancestor::nav)] | .//tr | .//figcaption | .//summary', $body) as $node) {
                $line = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                if ($line !== '') $lines[] = $node->nodeName === 'li' ? '• '.$line : $line;
            }
            if (! $lines) throw new RuntimeException('Isi artikel kosong.');
            preg_match('/"datePublished"\s*:\s*"(\d{4}-\d{2}-\d{2}[^" ]*)"/', $html, $date);
            $data += ['title' => $title, 'excerpt' => mb_substr($description, 0, 600), 'content' => implode("\n\n", $lines), 'meta_title' => mb_substr($first('//title'), 0, 180), 'meta_description' => mb_substr($description, 0, 300), 'published_at' => $date[1] ?? null];
        }
        return ['cover' => $cover, 'data' => $data];
    }

    private function localCover(string $root, string $url): ?string
    {
        $path = rawurldecode(str_replace('\\', '/', (string) parse_url($url, PHP_URL_PATH)));
        $assets = realpath($root.'/assets');
        if (! $assets || ! preg_match('~(?:^|/)assets/(.+\.(?:webp|png|jpe?g))$~iD', $path, $matches)) {
            return null;
        }

        $file = realpath($assets.'/'.$matches[1]);

        return $file && str_starts_with($file, $assets.DIRECTORY_SEPARATOR) && is_file($file) ? $file : null;
    }

    private function lebaranArticleCover(string $root, string $folder, string $slug): ?string
    {
        $index = $root.'/'.$folder.'/index.html';
        if (! is_file($index) || ! ($html = file_get_contents($index))) {
            return null;
        }

        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $image = $xpath->evaluate("string((//main//a[@href='{$slug}.html']/ancestor::*[.//img][1]//img/@src)[1])");

        return $this->localCover($root, $image);
    }

    private function productPrice(mixed $json): ?int
    {
        if (! is_array($json)) return null;
        $types = (array) ($json['@type'] ?? []);
        if (in_array('Product', $types, true) && isset($json['offers'])) {
            $offers = $json['offers'];
            if (array_is_list($offers)) $offers = $offers[0] ?? [];
            $price = $offers['price'] ?? $offers['lowPrice'] ?? null;
            if (is_numeric($price) && $price > 0) return (int) $price;
        }
        foreach ($json as $item) {
            if (is_array($item) && ($price = $this->productPrice($item)) !== null) return $price;
        }
        return null;
    }
}

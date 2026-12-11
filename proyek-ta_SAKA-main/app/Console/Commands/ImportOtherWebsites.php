<?php

namespace App\Console\Commands;

use App\Models\Website;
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
    protected $signature = 'saka:import-lain {site : goodiebag, wisuda, atau lebaran} {--apply : Simpan ke database lokal}';
    protected $description = 'Impor salinan konten Goodie Bag, Souvenir Wisuda, atau Souvenir Lebaran';

    public function handle(): int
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
        $root = base_path('../integrations/'.$site['dir']);
        $records = ['products' => [], 'articles' => []];
        $skipped = [];
        $disk = Storage::disk('public');
        $newFiles = [];
        try {
            foreach ([$site['products'] => 'products', 'blog' => 'articles'] as $folder => $type) {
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
            $counts = $db->transaction(function () use ($site, $key, $records, $disk, &$newFiles) {
                $website = Website::where('domain', $site['domain'])->lockForUpdate()->firstOrFail();
                $website->repository()->firstOrCreate([], ['owner' => $site['owner'], 'repository' => $site['repo'], 'branch' => $site['branch'], 'product_directory' => $site['products'], 'article_directory' => 'blog', 'image_directory' => $site['images']]);
                $counts = ['products' => 0, 'articles' => 0, 'duplicate' => 0];
                foreach ($records as $type => $items) {
                    $model = $website->{$type}()->getRelated();
                    foreach ($items as $item) {
                        $data = $item['data'];
                        if ($model->newQuery()->where('source_url', $data['source_url'])->exists()) {
                            $counts['duplicate']++;
                            continue;
                        }
                        if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
                            $data['slug'] = $key.'-'.$data['slug'];
                            if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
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
                        $website->{$type}()->create($data);
                        $counts[$type]++;
                    }
                }
                return $counts;
            });
            $this->info("Tersimpan: {$counts['products']} produk, {$counts['articles']} artikel; {$counts['duplicate']} duplikat dilewati.");
            return self::SUCCESS;
        } catch (Throwable $e) {
            if ($newFiles) {
                $disk->delete($newFiles);
            }
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    private function parsePage(string $root, string $folder, string $file, string $type, array $site, string $key): array
    {
        $slug = pathinfo($file, PATHINFO_FILENAME);
        $html = file_get_contents($file);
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
            if ($price === null || $price <= 0) {
                throw new RuntimeException('Harga belum jelas.');
            }
            $data += ['name' => $title, 'price' => $price, 'description' => $description];
        } else {
            $query = match ($key) {
                'goodiebag' => '//main//*[contains(concat(" ",normalize-space(@class)," ")," content-body ") or contains(concat(" ",normalize-space(@class)," ")," article-content ")]',
                'lebaran' => '//main//article[contains(concat(" ",normalize-space(@class)," ")," lb-article-body ")]',
                'wisuda' => '//main//article[contains(concat(" ",normalize-space(@class)," ")," prose ")]',
            };
            $body = $xpath->query($query)->item(0);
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

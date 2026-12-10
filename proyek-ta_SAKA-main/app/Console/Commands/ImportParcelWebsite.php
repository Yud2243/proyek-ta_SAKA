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

class ImportParcelWebsite extends Command
{
    protected $signature = 'saka:import-parcel {--apply : Simpan hasil impor ke database lokal}';

    protected $description = 'Impor salinan konten Parcel Lebaran ke SAKA lokal';

    public function handle(): int
    {
        $root = base_path('../integrations/parcel-lebaran');
        $disk = Storage::disk('public');
        $newFiles = [];

        try {
            $records = ['products' => [], 'articles' => []];
            foreach (['paket' => 'products', 'blog' => 'articles'] as $folder => $type) {
                $files = glob($root.'/'.$folder.'/*.html');
                if (! $files) {
                    throw new RuntimeException("Folder {$folder} tidak ditemukan atau kosong.");
                }
                foreach ($files as $file) {
                    // Paket custom dihitung oleh kalkulator dan tidak memiliki harga tetap.
                    if ($folder === 'paket' && basename($file) === 'parcel-custom.html') {
                        continue;
                    }
                    $records[$type][] = $this->parsePage($root, $folder, $file, $type);
                }
            }
            $this->info(count($records['products']).' produk dan '.count($records['articles']).' artikel terbaca.');
            if (! $this->option('apply')) {
                return self::SUCCESS;
            }

            $db = DB::connection();
            if (! app()->environment('local') || $db->getDriverName() !== 'mysql'
                || ! in_array($db->getConfig('host'), ['127.0.0.1', 'localhost'], true) || $db->getConfig('url')) {
                throw new RuntimeException('Impor hanya tersedia untuk MySQL lokal.');
            }

            $counts = $db->transaction(function () use ($records, $disk, &$newFiles) {
                $website = Website::where('domain', 'parcellebaran.web.id')->lockForUpdate()->firstOrFail();
                $website->repository()->firstOrCreate([], [
                    'owner' => 'fidarahmawanti-bit',
                    'repository' => 'parcel-lebaran',
                    'branch' => 'main',
                    'product_directory' => 'paket',
                    'article_directory' => 'blog',
                    'image_directory' => 'assets/images',
                ]);
                $counts = ['products' => 0, 'articles' => 0, 'skipped' => 0];
                foreach ($records as $type => $items) {
                    $model = $website->{$type}()->getRelated();
                    foreach ($items as $item) {
                        $data = $item['data'];
                        if ($model->newQuery()->where('source_url', $data['source_url'])->exists()) {
                            $counts['skipped']++;
                            continue;
                        }
                        if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
                            $data['slug'] = 'parcel-lebaran-'.$data['slug'];
                            if ($model->newQuery()->where('slug', $data['slug'])->exists()) {
                                $counts['skipped']++;
                                continue;
                            }
                        }
                        if ($item['cover']) {
                            $path = 'imports/parcel-lebaran/'.hash_file('sha256', $item['cover']).'.'.strtolower(pathinfo($item['cover'], PATHINFO_EXTENSION));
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
            $this->info("Tersimpan: {$counts['products']} produk, {$counts['articles']} artikel; {$counts['skipped']} duplikat dilewati.");
            return self::SUCCESS;
        } catch (Throwable $error) {
            if ($newFiles) {
                $disk->delete($newFiles);
            }
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }

    private function parsePage(string $root, string $folder, string $file, string $type): array
    {
        $slug = pathinfo($file, PATHINFO_FILENAME);
        $html = file_get_contents($file);
        if ($html === false || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw new RuntimeException("Halaman tidak dapat dibaca: {$slug}.");
        }
        $doc = new DOMDocument;
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($doc);
        $first = static fn (string $query): string => trim(preg_replace('/\s+/u', ' ', $xpath->evaluate("string(({$query})[1])")) ?? '');
        $title = $first('//main//h1');
        if ($title === '') {
            throw new RuntimeException("Judul tidak ditemukan: {$folder}/{$slug}.");
        }
        $description = $first('//meta[@name="description"]/@content');
        $coverUrl = $first('//meta[@property="og:image"]/@content');
        $coverPath = parse_url($coverUrl, PHP_URL_PATH) ?: '';
        $assets = realpath($root.'/assets/images');
        $relative = preg_replace('~^.*?/assets/images/~', 'assets/images/', str_replace('\\', '/', $coverPath));
        $cover = $assets && $relative ? realpath($root.'/'.ltrim(rawurldecode($relative), '/')) : false;
        if (! $cover || ! str_starts_with($cover, $assets.DIRECTORY_SEPARATOR) || ! preg_match('/\.(webp|png|jpe?g)$/iD', $cover)) {
            $cover = null;
        }
        $data = ['slug' => $slug, 'source_url' => 'https://www.parcellebaran.web.id/'.$folder.'/'.$slug, 'status' => 'published'];
        if ($type === 'products') {
            $price = $first('//*[contains(concat(" ",normalize-space(@class)," ")," product-current-price ")]');
            if (! preg_match('/Rp\s*([0-9]+(?:\.[0-9]{3})*)/iu', $price, $match)) {
                throw new RuntimeException("Harga tidak terbaca: {$slug}.");
            }
            $data += ['name' => $title, 'price' => (int) str_replace('.', '', $match[1]), 'description' => $description];
        } else {
            $body = $xpath->query('//article//*[contains(concat(" ",normalize-space(@class)," ")," article-content ")]')->item(0);
            if (! $body) {
                throw new RuntimeException("Isi artikel tidak ditemukan: {$slug}.");
            }
            $lines = [];
            foreach ($xpath->query('.//h2 | .//h3 | .//h4 | .//h5 | .//h6 | .//p[not(ancestor::li or ancestor::tr)] | .//li[not(descendant::li)] | .//tr | .//figcaption | .//summary', $body) as $node) {
                $line = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');
                if ($line !== '') {
                    $lines[] = $node->nodeName === 'li' ? '• '.$line : $line;
                }
            }
            if (! $lines) {
                throw new RuntimeException("Isi artikel kosong: {$slug}.");
            }
            preg_match('/"datePublished"\s*:\s*"(\d{4}-\d{2}-\d{2}[^" ]*)"/', $html, $date);
            $data += ['title' => $title, 'excerpt' => mb_substr($description, 0, 600), 'content' => implode("\n\n", $lines), 'meta_title' => mb_substr($first('//title'), 0, 180), 'meta_description' => mb_substr($description, 0, 300), 'published_at' => $date[1] ?? null];
        }
        return ['cover' => $cover, 'data' => $data];
    }
}

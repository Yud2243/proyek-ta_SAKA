<?php

namespace App\Support;

use App\Models\Product;
use App\Models\Website;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use JsonException;

class SouvenirProductEdit
{
    public function __construct(private GitHubContentClient $github) {}

    /** Publish only explicit public fields. The resulting deployment is unverified. */
    public function publish(Product $product, Website $website, array $data, ?UploadedFile $image): ?string
    {
        $repo = $website->repository;
        if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan') throw new DomainException('Repo pernikahan belum dikonfigurasi.');
        $url = parse_url((string) $product->source_url);
        if (! is_array($url) || ($url['scheme'] ?? '') !== 'https'
            || ! in_array($url['host'] ?? '', ['souvenirpernikahan.web.id', 'www.souvenirpernikahan.web.id'], true)
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])
            || ! preg_match('~^/produk/([a-z0-9]+(?:-[a-z0-9]+)*)(?:\.html)?/?$~D', $url['path'] ?? '', $matches)) {
            throw new DomainException('Alamat sumber produk tidak valid.');
        }
        $slug = $matches[1];
        if (($data['status'] ?? $product->status) !== $product->status || ($data['slug'] ?? $product->slug) !== $product->slug) {
            throw new DomainException('Perubahan status dan URL produk belum dapat disinkronkan. Simpan tanpa mengubahnya.');
        }
        $changes = [];
        foreach (['name', 'description'] as $field) {
            if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $product->{$field}) $changes[$field] = (string) $data[$field];
        }
        if (isset($changes['description']) && mb_strlen($changes['description']) > 10000) {
            throw new DomainException('Deskripsi yang disinkronkan maksimal 10.000 karakter.');
        }
        if (array_key_exists('public_price', $data)) {
            $newPrice = $data['public_price'];
            $newMax = $data['public_price_max'] ?? null;
            if (($newPrice === null || $newPrice === '') && $newMax !== null && $newMax !== '') throw new DomainException('Isi harga publik sebelum mengisi batas tertinggi.');
            if (($newPrice === null || $newPrice === '') && $product->public_price !== null) throw new DomainException('Menghapus harga publik belum didukung; isi harga publik terlebih dahulu.');
            $maxChanged = ($newMax === null || $newMax === '') !== ($product->public_price_max === null)
                || ($newMax !== null && $newMax !== '' && (float) $newMax !== (float) $product->public_price_max);
            if ($newPrice !== null && $newPrice !== '' && ($product->public_price === null || (float) $newPrice !== (float) $product->public_price || $maxChanged)) {
                $changes['public_price'] = (float) $newPrice;
                if ($newMax !== null && $newMax !== '') $changes['public_price_max'] = (float) $newMax;
            }
        }
        if (array_key_exists('category', $data) && (string) $data['category'] !== (string) $product->category) {
            $created = $this->github->readFile($repo, 'saka-created-content.json');
            if (! isset(json_decode($created['content'] ?? '', true)['products'][$slug])) {
                throw new DomainException('Kategori produk bawaan mengikuti halaman aslinya.');
            }
            $changes['details'] = ['category' => (string) $data['category']];
        }
        if (! $changes && ! $image) return null;

        $file = $this->github->readFile($repo, 'saka-product-edits.json');
        $builder = $this->github->readFile($repo, 'scripts/saka-product-editor.cjs');
        if (! $file || ! $builder) throw new DomainException('Sambungan edit belum dipasang di website. Perubahan online dibatalkan.');
        $deleted = $this->github->readFile($repo, 'saka-deleted-products.json');
        try {
            $manifest = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR);
            $deletedData = $deleted ? json_decode($deleted['content'], true, 512, JSON_THROW_ON_ERROR) : null;
        } catch (JsonException) {
            throw new DomainException('Data sinkronisasi di GitHub tidak valid.');
        }
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1 || ! isset($manifest['products']) || ! is_array($manifest['products'])
            || ! is_array($deletedData) || ($deletedData['version'] ?? null) !== 1 || ! isset($deletedData['slugs']) || ! is_array($deletedData['slugs'])) {
            throw new DomainException('Format data sinkronisasi di GitHub tidak valid.');
        }
        if (in_array($slug, $deletedData['slugs'], true)) throw new DomainException('Produk ini sudah ditandai terhapus dari website.');
        if (! $this->github->readFile($repo, 'produk/'.$slug.'.html')) {
            $created = $this->github->readFile($repo, 'saka-created-content.json');
            $createdData = $created ? json_decode($created['content'], true) : null;
            if (! is_array($createdData) || ($createdData['version'] ?? null) !== 1 || ! isset($createdData['products'][$slug])) {
                throw new DomainException('Halaman produk tidak ditemukan di GitHub.');
            }
        }

        if ($image) {
            $extension = match ($image->getMimeType()) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                default => throw new DomainException('Jenis foto tidak didukung.'),
            };
            $bytes = file_get_contents($image->getRealPath());
            if ($bytes === false) throw new DomainException('Foto tidak dapat dibaca.');
            $name = hash('sha256', $bytes).'-'.Str::lower(Str::random(12)).'.'.$extension;
            $path = 'assets/images/saka/'.$name;
            $this->github->writeFile($repo, $path, $bytes, null, 'Upload product image from SAKA Hub');
            $changes['image'] = '/'.$path;
        }
        $existing = $manifest['products'][$slug] ?? [];
        if (! is_array($existing)) throw new DomainException('Data produk di GitHub tidak valid.');
        if (array_key_exists('public_price', $changes)) unset($existing['public_price_max']);
        if (isset($changes['details'])) $changes['details'] += $existing['details'] ?? [];
        $manifest['products'][$slug] = array_merge($existing, $changes);
        if (count($manifest['products']) > 10000) throw new DomainException('Data produk di GitHub terlalu besar.');
        $result = $this->github->writeFile($repo, 'saka-product-edits.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", $file['sha'], 'Update product from SAKA Hub');
        return $result['commit_sha'];
    }
}

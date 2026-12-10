<?php

namespace App\Support;

use App\Models\Website;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use JsonException;

class SouvenirContentCreate
{
    public function __construct(private GitHubContentClient $github) {}

    /** Request static publication; a GitHub commit does not prove deployment. */
    public function publish(string $type, array $data, Website $website, ?UploadedFile $image): string
    {
        if (! in_array($type, ['products', 'articles'], true)) throw new DomainException('Jenis konten tidak didukung.');
        $repo = $website->repository;
        if (! $repo || $repo->owner !== 'Yud2243' || $repo->repository !== 'souvenir-pernikahan') throw new DomainException('Repo pernikahan belum dikonfigurasi.');
        $slug = $data['slug'] ?? '';
        if (! is_string($slug) || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) throw new DomainException('URL konten tidak valid.');
        if ($type === 'articles' && ! empty($data['published_at']) && \Illuminate\Support\Carbon::parse($data['published_at'])->isFuture()) {
            throw new DomainException('Publikasi terjadwal belum didukung; simpan sebagai draft terlebih dahulu.');
        }
        $file = $this->github->readFile($repo, 'saka-created-content.json');
        $builder = $this->github->readFile($repo, 'scripts/saka-created-content.cjs');
        $deleted = $this->github->readFile($repo, 'saka-deleted-products.json');
        if (! $file || ! $builder || ! $deleted) throw new DomainException('Sambungan konten baru belum dipasang di website.');
        try {
            $manifest = json_decode($file['content'], true, 512, JSON_THROW_ON_ERROR);
            $deletedData = json_decode($deleted['content'], true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('Data konten di GitHub tidak valid.');
        }
        if (! is_array($manifest) || ($manifest['version'] ?? null) !== 1 || ! isset($manifest['products'], $manifest['articles']) || ! is_array($manifest['products']) || ! is_array($manifest['articles'])
            || ! is_array($deletedData) || ($deletedData['version'] ?? null) !== 1 || ! isset($deletedData['slugs']) || ! is_array($deletedData['slugs'])) {
            throw new DomainException('Format data konten GitHub tidak valid.');
        }
        $folder = $type === 'products' ? 'produk' : 'blog';
        if (isset($manifest[$type][$slug]) || ($type === 'products' && in_array($slug, $deletedData['slugs'], true)) || $this->github->readFile($repo, $folder.'/'.$slug.'.html')) {
            throw new DomainException('URL sudah digunakan atau pernah dihapus di website. Pilih URL lain.');
        }
        if ($type === 'products') {
            $item = ['name' => (string) ($data['name'] ?? ''), 'description' => (string) ($data['description'] ?? '')];
            if (mb_strlen($item['description']) > 10000) throw new DomainException('Deskripsi maksimal 10.000 karakter untuk website.');
            if (isset($data['public_price'])) $item['public_price'] = (float) $data['public_price'];
            if (isset($data['public_price_max'])) {
                if (! isset($item['public_price'])) throw new DomainException('Isi harga publik sebelum batas tertinggi.');
                $item['public_price_max'] = (float) $data['public_price_max'];
            }
        } else {
            $item = ['title' => (string) ($data['title'] ?? ''), 'excerpt' => (string) ($data['excerpt'] ?? ''), 'content' => (string) ($data['content'] ?? '')];
            if (mb_strlen($item['content']) > 200000) throw new DomainException('Isi artikel maksimal 200.000 karakter untuk website.');
        }
        if ($image) {
            $extension = match ($image->getMimeType()) {
                'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
                default => throw new DomainException('Jenis foto tidak didukung.'),
            };
            $bytes = file_get_contents($image->getRealPath());
            if ($bytes === false) throw new DomainException('Foto tidak dapat dibaca.');
            $path = 'assets/images/saka/'.hash('sha256', $bytes).'-'.Str::lower(Str::random(12)).'.'.$extension;
            $this->github->writeFile($repo, $path, $bytes, null, 'Upload content image from SAKA Hub');
            $item['image'] = '/'.$path;
        }
        $manifest[$type][$slug] = $item;
        if (count($manifest[$type]) > 10000) throw new DomainException('Daftar konten GitHub terlalu besar.');
        $manifest['products'] = (object) $manifest['products'];
        $manifest['articles'] = (object) $manifest['articles'];
        $result = $this->github->writeFile($repo, 'saka-created-content.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", $file['sha'], 'Publish new content from SAKA Hub');
        return $result['commit_sha'];
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Website;
use App\Support\SouvenirProductEdit;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Throwable;

class TestSouvenirEditPreview extends Command
{
    protected $signature = 'saka:uji-edit-pratinjau {branch}';
    protected $description = 'Uji pengiriman edit dengan data percobaan hanya pada cabang pratinjau';

    public function handle(SouvenirProductEdit $editor): int
    {
        try {
            $branch = $this->argument('branch');
            if (! preg_match('/^saka-edit-preview-[a-z0-9]{10}$/D', $branch)) throw new DomainException('Hanya cabang pratinjau yang diizinkan.');
            $website = Website::where('domain', 'souvenirpernikahan.web.id')->firstOrFail();
            $repository = $website->repository;
            if (! $repository || $repository->owner !== 'Yud2243' || $repository->repository !== 'souvenir-pernikahan') throw new DomainException('Repo pernikahan tidak sesuai.');
            // Change the in-memory relation only; never save the preview branch to the database.
            $repository->branch = $branch;
            $website->setRelation('repository', $repository);
            $product = new Product([
                'name' => 'Produk Awal Percobaan', 'slug' => 'eco-tote-bag-kanvas-cutlery-set',
                'source_url' => 'https://souvenirpernikahan.web.id/produk/eco-tote-bag-kanvas-cutlery-set',
                'price' => 12345, 'status' => 'published',
            ]);
            $photo = base_path('../integrations/souvenir-pernikahan/assets/images/produk/modern/souvenir-tote-bag.webp');
            if (! is_file($photo)) throw new DomainException('Foto percobaan tidak ditemukan.');
            $file = new UploadedFile($photo, 'percobaan.webp', 'image/webp', null, true);
            $commit = $editor->publish($product, $website, [
                'name' => 'Produk Percobaan SAKA E2E', 'description' => 'Deskripsi percobaan pengujian SAKA.',
                'public_price' => 99000, 'public_price_max' => 120000, 'status' => 'published',
                'slug' => 'eco-tote-bag-kanvas-cutlery-set',
            ], $file);
            if (! $commit) throw new DomainException('Tidak ada perubahan percobaan yang dikirim.');
            $this->info('Edit percobaan dikirim ke cabang pratinjau. Commit: '.$commit);
            $this->line('Database SAKA dan branch utama tidak diubah. Deployment pratinjau belum diverifikasi.');
            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());
            return self::FAILURE;
        }
    }
}

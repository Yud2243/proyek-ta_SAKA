<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\SouvenirSiteContent;
use Illuminate\Console\Command;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ImportSouvenirWebsite extends Command
{
    protected $signature = 'saka:import-souvenir {--apply : Simpan hasil impor ke database lokal}';

    protected $description = 'Baca produk dan artikel dari salinan HTML Souvenir Pernikahan';

    public function handle(SouvenirSiteContent $source): int
    {
        $root = base_path('integrations/souvenir-pernikahan');
        $disk = Storage::disk('public');
        $newFiles = [];

        try {
            $items = [
                'products' => $source->read($root, 'produk'),
                'articles' => $source->read($root, 'blog'),
            ];
            $this->info(count($items['products']).' produk dan '.count($items['articles']).' artikel terbaca dari salinan HTML.');
            if (! $this->option('apply')) {
                return self::SUCCESS;
            }

            $database = DB::connection();
            if (! app()->environment('local') || $database->getDriverName() !== 'mysql'
                || ! in_array($database->getConfig('host'), ['127.0.0.1', 'localhost'], true)
                || $database->getConfig('url')) {
                throw new RuntimeException('Impor hanya tersedia untuk MySQL lokal.');
            }

            $imported = $database->transaction(function () use ($items, $disk, &$newFiles) {
                $website = Website::where('domain', SouvenirSiteContent::DOMAIN)->lockForUpdate()->firstOrFail();
                $counts = [];
                foreach ($items as $relation => $records) {
                    $associated = $website->{$relation}();
                    $model = $associated->getRelated();
                    $counts[$relation] = 0;
                    foreach ($records as $record) {
                        $data = $record['data'];
                        if ($model->newQuery()->where('source_url', $data['source_url'])->orWhere('slug', $data['slug'])->exists()) {
                            continue;
                        }

                        $filename = hash_file('sha256', $record['cover']).'.'.strtolower(pathinfo($record['cover'], PATHINFO_EXTENSION));
                        $directory = 'imports/souvenir-pernikahan';
                        $path = $directory.'/'.$filename;
                        if (! $disk->exists($path)) {
                            $newFiles[] = $path;
                            if (! $disk->putFileAs($directory, new File($record['cover']), $filename)) {
                                throw new RuntimeException("Gagal menyalin foto untuk {$data['slug']}.");
                            }
                        }
                        // Use a fresh relation because BelongsToMany::create attaches each record.
                        $website->{$relation}()->create($data + ['cover_image' => $path]);
                        $counts[$relation]++;
                    }
                }

                return $counts;
            });
        } catch (Throwable $error) {
            if ($newFiles) {
                $disk->delete($newFiles);
            }
            $this->error($error->getMessage());

            return self::FAILURE;
        }

        $this->info("Tersimpan: {$imported['products']} produk dan {$imported['articles']} artikel. Entri yang sudah ada dilewati.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\WebsiteArticleSync;
use DomainException;
use Illuminate\Console\Command;
use Throwable;

class SyncWebsiteArticles extends Command
{
    protected $signature = 'saka:sync-articles
        {domain? : Periksa satu website terhubung}
        {--watch : Periksa sekarang dan ulangi setiap menit}';

    protected $description = 'Impor artikel baru dan perbarui tanggal artikel dari website publik';

    public function handle(WebsiteArticleSync $importer): int
    {
        if (! $this->option('watch')) {
            return $this->syncOnce($importer);
        }

        while (true) {
            $startedAt = microtime(true);

            try {
                $this->line('Memeriksa artikel website.');
                $this->syncOnce($importer);
            } catch (Throwable $error) {
                report($error);
                $this->warn('Pemeriksaan artikel gagal. Pemeriksaan berikutnya tetap dijadwalkan.');
            }

            sleep(max(1, 60 - (int) (microtime(true) - $startedAt)));
        }
    }

    private function syncOnce(WebsiteArticleSync $importer): int
    {
        $domain = $this->argument('domain');
        $sites = Website::query()->with('repository')->where('is_active', true)
            ->whereIn('domain', array_keys(WebsiteArticleSync::blogs()))
            ->when($domain, fn ($query) => $query->where('domain', $domain))
            ->get();
        if ($domain && $sites->isEmpty()) {
            $this->error('Website aktif tidak ditemukan.');

            return self::FAILURE;
        }
        $failed = false;
        foreach ($sites as $site) {
            try {
                $result = $importer->sync($site);
                if ($result['baseline']) {
                    $this->info($site->domain.' terdaftar untuk pemantauan artikel.');
                } elseif ($result['imported'] > 0) {
                    $this->info($site->domain.' mengimpor '.$result['imported'].' artikel baru.');
                }
                if ($result['dates_updated'] > 0) {
                    $this->info($site->domain.' memperbarui tanggal '.$result['dates_updated'].' artikel.');
                }
            } catch (DomainException $error) {
                $failed = true;
                $this->warn($site->domain.' '.$error->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

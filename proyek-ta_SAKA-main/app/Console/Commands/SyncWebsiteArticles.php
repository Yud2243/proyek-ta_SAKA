<?php

namespace App\Console\Commands;

use App\Models\Website;
use App\Support\WebsiteArticleSync;
use DomainException;
use Illuminate\Console\Command;

class SyncWebsiteArticles extends Command
{
    protected $signature = 'saka:sync-articles {domain? : Periksa satu website terhubung}';

    protected $description = 'Ambil artikel baru dari website publik ke SAKA';

    public function handle(WebsiteArticleSync $importer): int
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
            } catch (DomainException $error) {
                $failed = true;
                $this->warn($site->domain.' '.$error->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

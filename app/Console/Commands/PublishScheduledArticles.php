<?php

namespace App\Console\Commands;

use App\Models\ArticleSchedule;
use App\Support\ScheduledArticlePublisher;
use Illuminate\Console\Command;
use Throwable;

class PublishScheduledArticles extends Command
{
    protected $signature = 'saka:publish-scheduled-articles {--watch : Periksa publikasi setiap menit}';

    protected $description = 'Terbitkan artikel dengan jadwal yang sudah tiba';

    public function handle(ScheduledArticlePublisher $publisher): int
    {
        if ($this->option('watch')) {
            $this->info('Pemeriksaan publikasi terjadwal berjalan setiap menit.');
        }

        do {
            $startedAt = microtime(true);
            $failed = false;
            try {
                $tasks = [
                    'publish' => ArticleSchedule::query()->due(),
                    'hide' => ArticleSchedule::query()->awaitingHide(),
                ];
                foreach ($tasks as $action => $query) {
                    foreach ($query->orderBy('publish_at')->pluck('article_id') as $articleId) {
                        try {
                            if ($publisher->{$action}($articleId) === false) {
                                $failed = true;
                            }
                        } catch (Throwable $error) {
                            report($error);
                            $this->warn("Publikasi artikel {$articleId} gagal.");
                            $failed = true;
                        }
                    }
                }
            } catch (Throwable $error) {
                report($error);
                $this->warn('Pemeriksaan publikasi terjadwal gagal.');
                $failed = true;
            }

            if (! $this->option('watch')) {
                return $failed ? self::FAILURE : self::SUCCESS;
            }
            sleep(max(1, 60 - (int) (microtime(true) - $startedAt)));
        } while (true);
    }
}

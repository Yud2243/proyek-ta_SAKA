<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand;
use Symfony\Component\Process\Process;

class ServeWithArticleSync extends ServeCommand
{
    protected $description = 'Run the local SAKA server with article synchronization';

    private ?Process $articleSync = null;

    public function handle()
    {
        if (! $this->getLaravel()->isLocal() || $this->articleSync !== null) {
            return parent::handle();
        }

        $watcher = new Process(
            [PHP_BINARY, base_path('artisan'), 'saka:sync-articles', '--watch', '--no-interaction'],
            base_path(),
            timeout: null,
        );
        $this->articleSync = $watcher;

        // Laravel's development server calls exit when it receives Ctrl+C.
        register_shutdown_function(static function () use ($watcher) {
            $watcher->stop(1);
        });

        try {
            $watcher->disableOutput()->start();
            $this->components->info('Pemeriksaan artikel dimulai dan dijadwalkan setiap menit.');

            return parent::handle();
        } finally {
            $watcher->stop(1);
            $this->articleSync = null;
        }
    }
}

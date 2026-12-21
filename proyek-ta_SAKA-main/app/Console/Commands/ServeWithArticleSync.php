<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand;
use Symfony\Component\Process\Process;

class ServeWithArticleSync extends ServeCommand
{
    protected $description = 'Run the local SAKA server with article synchronization and scheduled publication';

    /** @var list<Process> */
    private array $articleWorkers = [];

    public function handle()
    {
        if (! $this->getLaravel()->isLocal() || $this->articleWorkers) {
            return parent::handle();
        }

        // Laravel's development server calls exit when it receives Ctrl+C.
        register_shutdown_function(fn () => $this->stopArticleWorkers());

        try {
            foreach (['saka:sync-articles', 'saka:publish-scheduled-articles'] as $command) {
                $worker = new Process(
                    [PHP_BINARY, base_path('artisan'), $command, '--watch', '--no-interaction'],
                    base_path(),
                    timeout: null,
                );
                $this->articleWorkers[] = $worker;
                $worker->disableOutput()->start();
            }
            $this->components->info('Sinkronisasi dan publikasi terjadwal artikel berjalan setiap menit.');

            return parent::handle();
        } finally {
            $this->stopArticleWorkers();
        }
    }

    private function stopArticleWorkers(): void
    {
        foreach ($this->articleWorkers as $worker) {
            $worker->stop(1);
        }
        $this->articleWorkers = [];
    }
}

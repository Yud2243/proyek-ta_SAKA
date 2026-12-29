<?php

namespace App\Console\Commands;

use App\Support\PublicationCheck;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VerifyPublications extends Command
{
    protected $signature = 'saka:verify-publications';

    protected $description = 'Periksa SHA build, daftar dan halaman publik setelah pengiriman ke GitHub';

    public function handle(): int
    {
        $checks = DB::table('publication_checks')->where('status', 'pending')->oldest('updated_at')->limit(10)->get();
        foreach ($checks as $check) {
            $reason = PublicationCheck::mismatch($check);
            $expired = now()->subMinutes(30)->gt($check->created_at);
            $status = $reason === null ? 'verified' : ($expired ? 'unverified' : 'pending');
            DB::table('publication_checks')->where('id', $check->id)->where('status', 'pending')
                ->update(['status' => $status, 'reason' => $reason, 'updated_at' => now()]);
            $this->line($check->domain.$check->path.' '.$status.' '.$reason);
        }

        return self::SUCCESS;
    }
}

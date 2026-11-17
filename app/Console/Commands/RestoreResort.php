<?php

namespace App\Console\Commands;

use App\Services\ResortBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('resort:restore {archive : Encrypted backup archive} {--verify-only : Verify without extracting a recovery copy}')]
#[Description('Verify a backup or restore an isolated recovery copy without overwriting live data')]
class RestoreResort extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ResortBackup $backup): int
    {
        try {
            if ($this->option('verify-only')) {
                $manifest = $backup->verify($this->argument('archive'));
                $this->info('Verified '.count($manifest['entries']).' backup entries.');
            } else {
                $directory = $backup->restoreCopy($this->argument('archive'));
                $this->info('Recovery copy restored and database integrity verified: '.$directory);
                $this->comment('Live data was not overwritten. Recovered sessions, reset tokens, queues, and cache were cleared to prevent replay.');
                $this->comment('Before switching to the recovery copy: stop workers, enable maintenance mode, preserve a current backup, and reconcile payments with the provider.');
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Recovery failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}

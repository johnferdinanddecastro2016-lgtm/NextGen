<?php

namespace App\Console\Commands;

use App\Services\ResortBackup;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('resort:backup')]
#[Description('Create and verify an encrypted SQLite database and uploaded-file backup')]
class BackupResort extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ResortBackup $backup): int
    {
        try {
            $path = $backup->create();
            $this->info('Encrypted backup and checksums verified: '.$path);
            $this->comment('Keep the encryption key separately. Maintain an independent copy outside this machine.');

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Backup failed: '.$exception->getMessage());

            return self::FAILURE;
        }
    }
}

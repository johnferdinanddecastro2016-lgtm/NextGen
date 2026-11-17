<?php

namespace App\Console\Commands;

use App\Services\LanConfiguration;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('resort:configure-lan {address} {--port=8443} {--rotate-default-owner}')]
#[Description('Prepare HTTPS LAN settings and optionally replace a default owner password')]
class ConfigureLan extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(LanConfiguration $configuration): int
    {
        $result = $configuration->configure($this->argument('address'), (int) $this->option('port'), app()->environmentFilePath(), (bool) $this->option('rotate-default-owner'));
        $this->info('LAN URL: '.$result['url']);
        $this->line('Certificate: '.$result['certificate']);
        if ($result['password']) {
            $this->warn('Default owner password replaced. Save these credentials now:');
            $this->line('Username: '.$result['username']);
            $this->line('Password: '.$result['password']);
        }
        $this->comment('LAN HTTPS is configured. Existing email, SMS, and payment provider settings are preserved.');

        return self::SUCCESS;
    }
}

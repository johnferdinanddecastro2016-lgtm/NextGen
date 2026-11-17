<?php

namespace App\Console\Commands;

use App\Services\IntegrationReadiness;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('resort:check-production {--json : Output readiness results as JSON}')]
#[Description('Report production blockers without changing settings or sending notifications')]
class CheckProductionReadiness extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(IntegrationReadiness $readiness): int
    {
        $checks = $readiness->productionChecks();
        $ready = collect($checks)->every('ready');
        if ($this->option('json')) {
            $this->line(json_encode(['ready' => $ready, 'checks' => $checks, 'integrations' => $readiness->checks(), 'live_verification_required' => true], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return $ready ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Check', 'Result', 'Requirement'], array_map(fn (array $check): array => [$check['name'], $check['ready'] ? 'PASS' : 'ACTION REQUIRED', $check['detail']], $checks));
        $this->comment('Integration configuration is checked separately; credentials alone do not prove delivery or payment acceptance.');
        foreach ($readiness->checks() as $check) {
            $this->line($check['name'].': '.($check['configured'] ? 'configuration present' : 'setup required'));
        }
        $this->line($ready ? 'Configuration checks passed. Complete live transaction, delivery, and staff acceptance tests before launch.' : 'Production blockers remain. Do not treat this environment as launch-ready.');

        return $ready ? self::SUCCESS : self::FAILURE;
    }
}

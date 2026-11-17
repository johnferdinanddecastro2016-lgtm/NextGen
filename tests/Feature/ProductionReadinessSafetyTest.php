<?php

namespace Tests\Feature;

use App\Services\IntegrationReadiness;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductionReadinessSafetyTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_a_future_worker_heartbeat_cannot_hide_an_unobserved_worker(): void
    {
        $this->freezeTime();
        config(['queue.default' => 'database']);
        Cache::put('operations:queue_heartbeat', now()->addDay()->timestamp);

        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');

        $this->assertFalse($checks['Queue worker observed']['ready']);
    }

    public function test_a_second_folder_is_not_independent_storage_without_operator_verification(): void
    {
        $directory = storage_path('framework/testing/mirror-'.Str::uuid());
        File::ensureDirectoryExists($directory);
        File::put($directory.'/primary.zip', 'primary');
        File::put($directory.'/mirror.zip', 'primary');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        config(['backup.mirror_directory' => $directory, 'backup.mirror_independent' => false]);
        Cache::put('operations:last_backup', now()->timestamp);
        Cache::put('operations:last_backup_path', $directory.'/primary.zip');
        Cache::put('operations:last_backup_mirror', now()->timestamp);
        Cache::put('operations:last_backup_mirror_path', $directory.'/mirror.zip');

        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');

        $this->assertFalse($checks['Independent backup copy']['ready']);
        config(['backup.mirror_independent' => true]);
        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');
        $this->assertTrue($checks['Independent backup copy']['ready']);
        Cache::put('operations:last_backup_mirror_path', $directory.'/primary.zip');
        $checks = collect(app(IntegrationReadiness::class)->productionChecks())->keyBy('name');
        $this->assertFalse($checks['Independent backup copy']['ready']);
    }

    public function test_machine_readable_production_gate_returns_failure_and_preserves_live_verification_requirement(): void
    {
        $exitCode = Artisan::call('resort:check-production', ['--json' => true]);

        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(1, $exitCode);
        $this->assertFalse($report['ready']);
        $this->assertTrue($report['live_verification_required']);
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TestEnvironmentSafetyTest extends TestCase
{
    public function test_inherited_production_environment_and_cached_config_cannot_reach_the_live_database(): void
    {
        $directory = storage_path('framework/testing/environment-'.Str::uuid());
        File::ensureDirectoryExists($directory);
        $cache = $directory.'/production-config.php';
        $database = $directory.'/live.sqlite';
        File::put($cache, '<?php throw new RuntimeException("Production configuration must never be loaded by tests.");');
        File::put($database, 'Live database sentinel: must not be modified.');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($directory));
        $process = new Process([PHP_BINARY, 'vendor/phpunit/phpunit/phpunit', '--no-coverage', '--do-not-cache-result', 'tests/Feature/IsolatedDatabaseProbeTest.php'], base_path(), [
            'APP_ENV' => 'production', 'APP_CONFIG_CACHE' => $cache, 'APP_ROUTES_CACHE' => $cache,
            'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => $database, 'DB_URL' => 'mysql://invalid:invalid@127.0.0.1/live',
        ]);
        $process->setTimeout(30);

        $process->run();

        $this->assertSame('Live database sentinel: must not be modified.', File::get($database));
        $this->assertFileExists($cache);
        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }
}

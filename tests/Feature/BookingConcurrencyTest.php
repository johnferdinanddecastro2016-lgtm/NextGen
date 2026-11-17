<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BookingConcurrencyTest extends TestCase
{
    #[TestWith([2, 1, 1])]
    #[TestWith([8, 8, 10])]
    public function test_independent_processes_cannot_reserve_more_than_the_available_units(int $workers, int $attemptsPerWorker, int $inventory): void
    {
        $database = tempnam(storage_path('framework/testing'), 'booking-');
        $barrier = $database.'.start';
        config(['database.connections.concurrent_test' => array_replace(config('database.connections.sqlite'), ['database' => $database])]);
        $processes = [];
        $actor = User::factory()->make(['role' => 'staff']);

        try {
            Artisan::call('migrate', ['--database' => 'concurrent_test', '--force' => true, '--no-interaction' => true]);
            $actor->setConnection('concurrent_test');
            $actor->save();
            $room = Resource::on('concurrent_test')->create(['name' => 'Concurrency space', 'type' => $inventory === 1 ? 'Room' : 'Cottage', 'quantity' => $inventory, 'rate' => 1000, 'capacity' => 4, 'status' => 'available', 'is_active' => true]);
            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::statement('PRAGMA busy_timeout=30000');
echo "ready\n";
flush();
while (!file_exists($argv[2])) { usleep(1000); }
for ($attempt = 0; $attempt < (int) $argv[3]; $attempt++) {
    try {
        (new App\BookingWorkflow)->create(['resource_id' => (int) $argv[1], 'units' => 1, 'guest_name' => 'Concurrency Guest', 'guest_email' => 'concurrency@example.test', 'guest_phone' => '09171234567', 'check_in' => '2030-12-01', 'check_out' => '2030-12-03', 'guests' => 2, 'payment_method' => 'cash', 'guest_address' => 'Manila', 'privacy_consent' => true], App\Models\User::firstOrFail());
        echo "reserved\n";
    } catch (Illuminate\Validation\ValidationException $exception) {
        echo "conflict\n";
    }
}
PHP;
            for ($worker = 0; $worker < $workers; $worker++) {
                $process = new Process([PHP_BINARY, '-r', $script, (string) $room->id, $barrier, (string) $attemptsPerWorker], base_path(), [
                    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '',
                    'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database', 'SMS_ENABLED' => 'false',
                ]);
                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output): bool => str_contains($output, 'ready')));
            }
            file_put_contents($barrier, 'go');
            $outputs = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
                $outputs[] = $process->getOutput();
            }

            $combinedOutput = implode('', $outputs);
            $this->assertSame($inventory, substr_count($combinedOutput, "reserved\n"));
            $this->assertSame($workers * $attemptsPerWorker - $inventory, substr_count($combinedOutput, "conflict\n"));
            $this->assertSame($inventory, Booking::on('concurrent_test')->count());
            $this->assertSame($inventory, (int) Booking::on('concurrent_test')->sum('units'));
            $this->assertSame($inventory, DB::connection('concurrent_test')->table('customers')->count());
            $this->assertSame($inventory, DB::connection('concurrent_test')->table('activities')->where('type', 'booking_created')->count());
            $this->assertSame(0, DB::connection('concurrent_test')->table('payments')->count());
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
            DB::disconnect('concurrent_test');
            foreach ([$database, $barrier] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}

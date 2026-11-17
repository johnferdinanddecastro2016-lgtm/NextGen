<?php

namespace Tests\Feature;

use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class BookingInterruptionRecoveryTest extends TestCase
{
    #[TestWith(['before_commit', 0])]
    #[TestWith(['after_commit', 1])]
    public function test_restart_recovers_consistent_booking_records_after_process_termination(string $point, int $committedBookings): void
    {
        $database = tempnam(storage_path('framework/testing'), 'interruption-');
        config(['database.connections.interruption_test' => array_replace(config('database.connections.sqlite'), ['database' => $database])]);
        $process = null;

        try {
            Artisan::call('migrate', ['--database' => 'interruption_test', '--force' => true, '--no-interaction' => true]);
            $staff = User::factory()->make(['role' => 'staff']);
            $staff->setConnection('interruption_test');
            $staff->save();
            $room = Resource::on('interruption_test')->create(['name' => 'Interruption room', 'type' => 'Room', 'rate' => 1000, 'capacity' => 4, 'quantity' => 1, 'status' => 'available', 'is_active' => true]);
            $environment = ['APP_ENV' => 'testing', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '', 'CACHE_STORE' => 'array', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'database', 'SMS_ENABLED' => 'false'];
            $script = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Facades\DB::beginTransaction();
(new App\BookingWorkflow)->create(['resource_id' => (int) $argv[1], 'guest_name' => 'Interruption guest', 'guest_email' => 'interruption@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => '2031-06-01', 'check_out' => '2031-06-03', 'guests' => 1, 'units' => 1, 'payment_method' => 'cash', 'privacy_consent' => true], App\Models\User::firstOrFail());
if ($argv[2] === 'after_commit') {
    Illuminate\Support\Facades\DB::commit();
}
echo "transaction_barrier\n";
flush();
while (true) {
    usleep(100000);
}
PHP;
            $process = new Process([PHP_BINARY, '-r', $script, (string) $room->id, $point], base_path(), $environment);
            $process->setTimeout(30);
            $process->start();
            $this->assertTrue($process->waitUntil(fn ($type, $output): bool => str_contains($output, 'transaction_barrier')), $process->getErrorOutput());
            $process->stop(0);
            $this->assertFalse($process->isRunning());

            $restart = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = Illuminate\Support\Facades\DB::connection();
$snapshot = ['integrity' => $connection->select('PRAGMA integrity_check')[0]->integrity_check];
foreach (['bookings', 'customers', 'activities', 'notification_deliveries', 'jobs', 'payments'] as $table) {
    $snapshot[$table] = $connection->table($table)->count();
}
(new App\BookingWorkflow)->create(['resource_id' => (int) $argv[1], 'guest_name' => 'Restart guest', 'guest_email' => 'restart@example.test', 'guest_phone' => '09171234567', 'guest_address' => 'Manila', 'check_in' => '2031-06-04', 'check_out' => '2031-06-05', 'guests' => 1, 'units' => 1, 'payment_method' => 'cash', 'privacy_consent' => true], App\Models\User::firstOrFail());
$snapshot['bookings_after_restart_write'] = App\Models\Booking::count();
echo json_encode($snapshot, JSON_THROW_ON_ERROR);
PHP;
            $restarted = new Process([PHP_BINARY, '-r', $restart, (string) $room->id], base_path(), $environment);
            $restarted->setTimeout(30);
            $restarted->run();
            $this->assertSame(0, $restarted->getExitCode(), $restarted->getErrorOutput());
            $snapshot = json_decode($restarted->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertSame('ok', $snapshot['integrity']);
            foreach (['bookings', 'customers', 'activities', 'notification_deliveries', 'jobs'] as $table) {
                $this->assertSame($committedBookings, $snapshot[$table], $table);
            }
            $this->assertSame(0, $snapshot['payments']);
            $this->assertSame($committedBookings + 1, $snapshot['bookings_after_restart_write']);
        } finally {
            if ($process?->isRunning()) {
                $process->stop(0);
            }
            DB::purge('interruption_test');
            foreach ([$database, $database.'-journal', $database.'-wal', $database.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}

<?php

namespace Tests\Feature;

use App\Services\ResortBackup;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use SQLite3;
use Tests\TestCase;
use ZipArchive;

class BackupRecoveryTest extends TestCase
{
    public function test_encrypted_backup_restores_database_and_uploads_without_overwriting_live_data(): void
    {
        $source = $this->sourceDatabase();
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('payment-receipts/proof.pdf', 'private receipt');
        Storage::disk('public')->put('uploads/room.jpg', 'room photo');
        $backup = app(ResortBackup::class);

        $archive = $backup->create();
        $manifest = $backup->verify($archive);
        $this->assertArrayHasKey('database.sqlite', $manifest['entries']);
        $this->assertArrayHasKey('files/private/payment-receipts/proof.pdf', $manifest['entries']);
        $this->assertArrayHasKey('files/public/uploads/room.jpg', $manifest['entries']);
        $zip = new ZipArchive;
        $zip->open($archive);
        $this->assertSame(ZipArchive::EM_AES_256, $zip->statName('database.sqlite')['encryption_method']);
        $zip->close();
        $source->exec("UPDATE resources SET name='Changed after backup'");
        $recovery = $backup->restoreCopy($archive);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($recovery));
        $restored = new SQLite3($recovery.'/database.sqlite');
        $this->assertSame('Original room', $restored->querySingle('SELECT name FROM resources'));
        $this->assertSame('Changed after backup', $source->querySingle('SELECT name FROM resources'));
        $this->assertSame(0, $restored->querySingle('SELECT COUNT(*) FROM jobs'));
        $this->assertSame(0, $restored->querySingle('SELECT COUNT(*) FROM sessions'));
        $this->assertSame('ok', $restored->querySingle('PRAGMA integrity_check'));
        $this->assertSame('private receipt', file_get_contents($recovery.'/private/payment-receipts/proof.pdf'));
        $this->assertSame('room photo', file_get_contents($recovery.'/public/uploads/room.jpg'));
        $this->assertNotNull(Cache::get('operations:last_restore_test'));
        $restored->close();
        $source->close();
    }

    public function test_wrong_backup_key_cannot_restore_an_archive(): void
    {
        $source = $this->sourceDatabase();
        Storage::fake('local');
        Storage::fake('public');
        $archive = app(ResortBackup::class)->create();
        config(['backup.password' => str_repeat('different-key-', 4)]);

        $this->artisan('resort:restore', ['archive' => $archive, '--verify-only' => true])->assertFailed();

        $this->assertNull(Cache::get('operations:last_restore_test'));
        $this->assertSame('Original room', $source->querySingle('SELECT name FROM resources'));
        $source->close();
    }

    public function test_public_backup_directory_is_refused(): void
    {
        $source = $this->sourceDatabase();
        Storage::fake('local');
        Storage::fake('public');
        config(['backup.directory' => public_path('unsafe-backups')]);

        $this->artisan('resort:backup')->assertFailed();

        $this->assertDirectoryDoesNotExist(public_path('unsafe-backups'));
        $this->assertNull(Cache::get('operations:last_backup'));
        $source->close();
    }

    public function test_backup_copies_a_verified_archive_to_the_configured_mirror(): void
    {
        $source = $this->sourceDatabase();
        Storage::fake('local');
        Storage::fake('public');
        config(['backup.mirror_directory' => config('backup.directory').'-mirror']);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory(config('backup.mirror_directory')));

        $archive = app(ResortBackup::class)->create();

        $this->assertSame(hash_file('sha256', $archive), hash_file('sha256', config('backup.mirror_directory').'/'.basename($archive)));
        $this->assertNotNull(Cache::get('operations:last_backup_mirror'));
        $source->close();
    }

    #[TestWith(['files/private/../../escape.txt'])]
    #[TestWith(['files/private/.. /escape.txt'])]
    public function test_unsafe_archive_paths_are_rejected_before_any_recovery_files_are_written(string $entry): void
    {
        $source = $this->sourceDatabase();
        $archive = dirname(config('backup.directory')).'/unsafe.zip';
        $zip = new ZipArchive;
        $zip->open($archive, ZipArchive::CREATE);
        $entries = ['database.sqlite' => hash('sha256', 'database'), $entry => hash('sha256', 'payload')];
        foreach (['database.sqlite' => 'database', $entry => 'payload', 'manifest.json' => json_encode(['version' => 1, 'created_at' => now()->toIso8601String(), 'entries' => $entries])] as $name => $contents) {
            $zip->addFromString($name, $contents);
            $zip->setEncryptionName($name, ZipArchive::EM_AES_256, config('backup.password'));
        }
        $zip->close();

        $this->artisan('resort:restore', ['archive' => $archive])->assertFailed();

        $this->assertNull(Cache::get('operations:last_restore_test'));
        $source->close();
    }

    private function sourceDatabase(): SQLite3
    {
        $directory = storage_path('framework/testing/backup-'.Str::uuid());
        File::ensureDirectoryExists($directory);
        config(['backup.directory' => $directory.'/archives', 'backup.password' => str_repeat('test-backup-key-', 3), 'backup.mirror_directory' => null]);
        config(['database.default' => 'backup_test', 'database.connections.backup_test' => array_replace(config('database.connections.sqlite'), ['database' => $directory.'/source.sqlite'])]);
        $source = new SQLite3($directory.'/source.sqlite');
        $source->exec("CREATE TABLE resources (id INTEGER PRIMARY KEY, name TEXT); INSERT INTO resources VALUES(1, 'Original room'); CREATE TABLE jobs (id INTEGER); INSERT INTO jobs VALUES(1); CREATE TABLE sessions (id INTEGER); INSERT INTO sessions VALUES(1)");
        $this->beforeApplicationDestroyed(function () use ($directory): void {
            DB::purge('backup_test');
            File::deleteDirectory($directory);
        });

        return $source;
    }
}

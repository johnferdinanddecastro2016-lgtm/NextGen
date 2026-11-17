<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use SQLite3;
use ZipArchive;

class ResortBackup
{
    public function create(): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite' || ! is_file($connection->getDatabaseName())) {
            throw new RuntimeException('The built-in backup supports file-backed SQLite. Configure database-provider snapshots for other database engines.');
        }
        $password = $this->password();
        $directory = (string) config('backup.directory');
        $this->assertPrivateDirectory($directory);
        File::ensureDirectoryExists($directory, 0700);
        chmod($directory, 0700);
        $snapshot = $directory.'/snapshot-'.Str::uuid().'.sqlite';
        $archive = $directory.'/resort-'.now()->format('Ymd-His').'-'.Str::uuid().'.zip';
        $zip = new ZipArchive;
        $opened = false;
        $verified = false;
        try {
            $source = new SQLite3($connection->getDatabaseName(), SQLITE3_OPEN_READONLY);
            $source->busyTimeout(15000);
            $destination = new SQLite3($snapshot);
            try {
                if (! $source->backup($destination) || $destination->querySingle('PRAGMA integrity_check') !== 'ok') {
                    throw new RuntimeException('Database snapshot could not be verified.');
                }
            } finally {
                $source->close();
                $destination->close();
            }
            if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
                throw new RuntimeException('Backup archive could not be created.');
            }
            $opened = true;
            $entries = [];
            $add = function (string $path, string $name) use ($zip, $password, &$entries): void {
                if (! $zip->addFile($path, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
                    throw new RuntimeException('Backup encryption failed. No unencrypted backup will be retained.');
                }
                $entries[$name] = hash_file('sha256', $path);
            };
            $add($snapshot, 'database.sqlite');
            foreach (['local' => 'private', 'public' => 'public'] as $disk => $prefix) {
                $root = Storage::disk($disk)->path('');
                foreach (File::isDirectory($root) ? File::allFiles($root) : [] as $file) {
                    if (! $file->isLink() && $file->getFilename() !== '.gitignore' && ! str_starts_with($file->getFilename(), '.env')) {
                        $add($file->getPathname(), 'files/'.$prefix.'/'.str_replace('\\', '/', $file->getRelativePathname()));
                    }
                }
            }
            $zip->addFromString('manifest.json', json_encode(['version' => 1, 'created_at' => now()->toIso8601String(), 'entries' => $entries], JSON_THROW_ON_ERROR));
            if (! $zip->setEncryptionName('manifest.json', ZipArchive::EM_AES_256, $password) || ! $zip->close()) {
                throw new RuntimeException('Encrypted backup archive could not be finalized.');
            }
            $opened = false;
            chmod($archive, 0600);
            $this->verify($archive);
            $verified = true;
            Cache::put('operations:last_backup', now()->timestamp, now()->addDays(35));
            Cache::put('operations:last_backup_path', $archive, now()->addDays(35));
            $mirror = config('backup.mirror_directory');
            if (filled($mirror)) {
                $this->assertPrivateDirectory($mirror);
                if (realpath($mirror) === realpath($directory)) {
                    throw new RuntimeException('The backup mirror must be a separate directory.');
                }
                File::ensureDirectoryExists($mirror, 0700);
                $copy = rtrim($mirror, '/\\').'/'.basename($archive);
                if (! File::copy($archive, $copy) || ! hash_equals(hash_file('sha256', $archive), hash_file('sha256', $copy))) {
                    throw new RuntimeException('The local backup was created, but its mirror copy could not be verified.');
                }
                Cache::put('operations:last_backup_mirror', now()->timestamp, now()->addDays(35));
                Cache::put('operations:last_backup_mirror_path', $copy, now()->addDays(35));
            }

            return $archive;
        } catch (\Throwable $exception) {
            if ($opened) {
                try {
                    $zip->close();
                } catch (\Throwable) {
                }
            }
            if (is_file($archive) && ! $verified) {
                File::delete($archive);
            }
            throw $exception;
        } finally {
            File::delete($snapshot);
        }
    }

    /** @return array{version: int, created_at: string, entries: array<string, string>} */
    public function verify(string $archive): array
    {
        $zip = $this->open($archive);
        try {
            $manifest = $this->manifest($zip);
            foreach ($manifest['entries'] as $name => $hash) {
                $stream = $zip->getStream($name);
                if (! is_resource($stream)) {
                    throw new RuntimeException('Backup entry could not be decrypted.');
                }
                try {
                    $digest = hash_init('sha256');
                    hash_update_stream($digest, $stream);
                    if (! hash_equals($hash, hash_final($digest))) {
                        throw new RuntimeException('Backup checksum verification failed.');
                    }
                } finally {
                    fclose($stream);
                }
            }

            return $manifest;
        } finally {
            $zip->close();
        }
    }

    public function restoreCopy(string $archive): string
    {
        $manifest = $this->verify($archive);
        $directory = storage_path('app/recovery/'.Str::uuid());
        File::ensureDirectoryExists($directory, 0700);
        $zip = $this->open($archive);
        try {
            foreach ($manifest['entries'] as $name => $hash) {
                $target = $directory.'/'.preg_replace('#^files/#', '', $name);
                File::ensureDirectoryExists(dirname($target), 0700);
                $input = $zip->getStream($name);
                $output = fopen($target, 'xb');
                if (! is_resource($input) || ! is_resource($output)) {
                    throw new RuntimeException('Recovery file could not be created.');
                }
                try {
                    if (stream_copy_to_stream($input, $output) === false) {
                        throw new RuntimeException('Recovery file could not be written.');
                    }
                } finally {
                    fclose($input);
                    fclose($output);
                }
                chmod($target, 0600);
                if (! hash_equals($hash, hash_file('sha256', $target))) {
                    throw new RuntimeException('Restored file checksum verification failed.');
                }
            }
            $database = new SQLite3($directory.'/database.sqlite');
            try {
                if ($database->querySingle('PRAGMA integrity_check') !== 'ok') {
                    throw new RuntimeException('Recovered database failed its integrity check.');
                }
                foreach (['jobs', 'failed_jobs', 'job_batches', 'sessions', 'password_reset_tokens', 'cache', 'cache_locks'] as $table) {
                    if ($database->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type='table' AND name='".$table."'") > 0) {
                        $database->exec('DELETE FROM "'.$table.'"');
                    }
                }
            } finally {
                $database->close();
            }
            Cache::put('operations:last_restore_test', now()->timestamp, now()->addDays(35));

            return $directory;
        } finally {
            $zip->close();
        }
    }

    private function password(): string
    {
        $password = (string) config('backup.password');
        if (strlen($password) < 32) {
            throw new RuntimeException('A backup encryption key of at least 32 characters is required. Keep it separately from backup archives.');
        }

        return $password;
    }

    private function assertPrivateDirectory(string $directory): void
    {
        if (! preg_match('#^([A-Za-z]:[/\\\\]|/)#', $directory)) {
            throw new RuntimeException('The backup directory must be an absolute private path.');
        }
        $path = strtolower(str_replace('\\', '/', File::isDirectory($directory) ? realpath($directory) : $directory));
        $public = strtolower(str_replace('\\', '/', realpath(public_path())));
        $uploads = strtolower(str_replace('\\', '/', realpath(Storage::disk('public')->path('')) ?: Storage::disk('public')->path('')));
        $privateUploads = strtolower(str_replace('\\', '/', realpath(Storage::disk('local')->path('')) ?: Storage::disk('local')->path('')));
        if (str_contains($path, '/../') || str_ends_with($path, '/..') || $path === $public || str_starts_with($path, $public.'/') || $path === rtrim($uploads, '/') || str_starts_with($path, rtrim($uploads, '/').'/') || $path === rtrim($privateUploads, '/') || str_starts_with($path, rtrim($privateUploads, '/').'/')) {
            throw new RuntimeException('Backups must be kept outside the public web directory and upload storage roots.');
        }
    }

    private function open(string $archive): ZipArchive
    {
        $zip = new ZipArchive;
        if (! is_file($archive) || $zip->open($archive, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Backup archive could not be opened.');
        }
        $zip->setPassword($this->password());

        return $zip;
    }

    /** @return array{version: int, created_at: string, entries: array<string, string>} */
    private function manifest(ZipArchive $zip): array
    {
        if (($zip->statName('manifest.json')['encryption_method'] ?? null) !== ZipArchive::EM_AES_256) {
            throw new RuntimeException('An encrypted backup manifest is required.');
        }
        $contents = $zip->getFromName('manifest.json');
        if (! is_string($contents)) {
            throw new RuntimeException('Backup manifest could not be decrypted. Check the backup key.');
        }
        $manifest = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (($manifest['version'] ?? null) !== 1 || ! is_array($manifest['entries'] ?? null) || ! isset($manifest['entries']['database.sqlite']) || $zip->numFiles !== count($manifest['entries']) + 1) {
            throw new RuntimeException('Unsupported or incomplete backup manifest.');
        }
        foreach ($manifest['entries'] as $name => $hash) {
            if (! is_string($name) || ! preg_match('#^(database\.sqlite|files/(public|private)/[^:\x00\\\\]+)$#D', $name) || in_array('..', explode('/', $name), true) || ! is_string($hash) || ! preg_match('/^[a-f0-9]{64}$/D', $hash)) {
                throw new RuntimeException('Unsafe backup entry was rejected.');
            }
            foreach (explode('/', $name) as $part) {
                if ($part === '' || rtrim($part, '. ') !== $part) {
                    throw new RuntimeException('Unsafe backup path segment was rejected.');
                }
            }
            if (($zip->statName($name)['encryption_method'] ?? null) !== ZipArchive::EM_AES_256) {
                throw new RuntimeException('Every backup entry must be encrypted.');
            }
        }

        return $manifest;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

/**
 * A nightly backup a single-host install can restore from: the whole database (audit triggers and all, in one
 * consistent transaction) and every stored document, written side by side under storage/backups and kept for a
 * number of days. Copying the folder off the host is the operator's job; this command makes sure there is
 * something worth copying every night.
 */
#[Signature('cargoflow:backup {--keep=14 : Days of backups to keep} {--path= : Where to write (default storage/backups)}')]
#[Description('Dump the database and archive stored documents, then prune old backups')]
final class BackupCommand extends Command
{
    public function handle(): int
    {
        $directory = is_string($this->option('path')) && $this->option('path') !== '' ? $this->option('path') : storage_path('backups');
        File::ensureDirectoryExists($directory);
        $stamp = CarbonImmutable::now('UTC')->format('Ymd-His');

        /** @var array{host: string, port: int|string, database: string, username: string, password: string|null} $db */
        $db = config('database.connections.'.config('database.default'));
        $dump = $directory.'/database-'.$stamp.'.sql.gz';
        $files = $directory.'/files-'.$stamp.'.tar.gz';

        // The password travels in the environment, never on a command line another process could read.
        // bash, so pipefail turns a failed dump into a failed command instead of an empty, "successful" archive.
        $database = Process::env(['MYSQL_PWD' => (string) ($db['password'] ?? '')])->timeout(3600)->run(['bash', '-c', sprintf(
            'set -o pipefail; mysqldump --single-transaction --quick --routines --triggers --no-tablespaces -h %s -P %s -u %s %s | gzip -9 > %s',
            escapeshellarg($db['host']), escapeshellarg((string) $db['port']), escapeshellarg($db['username']), escapeshellarg($db['database']), escapeshellarg($dump),
        )]);
        if ($database->failed()) {
            File::delete($dump);
            Log::error('Backup: database dump failed', ['error' => $database->errorOutput()]);
            $this->error('Database dump failed: '.trim($database->errorOutput()));

            return self::FAILURE;
        }

        $archive = Process::timeout(3600)->run(['tar', '-czf', $files, '-C', storage_path('app'), '.']);
        if ($archive->failed()) {
            File::delete($files);
            Log::error('Backup: document archive failed', ['error' => $archive->errorOutput()]);
            $this->error('Document archive failed: '.trim($archive->errorOutput()));

            return self::FAILURE;
        }

        $removed = $this->prune($directory, max(1, (int) $this->option('keep')));
        $this->info(sprintf('Backup written: %s, %s (%d old file(s) removed).', basename($dump), basename($files), $removed));

        return self::SUCCESS;
    }

    private function prune(string $directory, int $keepDays): int
    {
        $cutoff = CarbonImmutable::now('UTC')->subDays($keepDays)->getTimestamp();
        $removed = 0;
        foreach (File::glob($directory.'/{database,files}-*.{sql.gz,tar.gz}', GLOB_BRACE) as $file) {
            if (File::lastModified($file) < $cutoff) {
                File::delete($file);
                $removed++;
            }
        }

        return $removed;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The nightly backup dumps the database with the password kept off the command line, archives stored
 * documents, prunes what is older than the retention, and fails loudly — leaving no half file — when the
 * dump fails.
 */
final class BackupCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/cf-backup-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    #[Test]
    public function it_dumps_the_database_archives_documents_and_prunes_old_backups(): void
    {
        Process::fake();
        $old = $this->directory.'/database-20200101-000000.sql.gz';
        $recent = $this->directory.'/files-20990101-000000.tar.gz';
        File::put($old, 'old');
        File::put($recent, 'recent');
        touch($old, now()->subDays(30)->getTimestamp());

        $this->artisan('cargoflow:backup', ['--path' => $this->directory, '--keep' => 14])->assertSuccessful();

        Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command)
            && str_contains($process->command[2] ?? '', 'mysqldump --single-transaction')
            && str_contains($process->command[2] ?? '', 'set -o pipefail')
            && ! str_contains($process->command[2] ?? '', (string) config('database.connections.mysql.password'))
            && array_key_exists('MYSQL_PWD', $process->environment));
        Process::assertRan(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'tar');

        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);
    }

    #[Test]
    public function a_failed_dump_fails_the_command_and_leaves_nothing_behind(): void
    {
        Process::fake([
            '*mysqldump*' => Process::result(errorOutput: 'Access denied', exitCode: 2),
            '*' => Process::result(),
        ]);

        $this->artisan('cargoflow:backup', ['--path' => $this->directory])->assertFailed();

        $this->assertSame([], File::glob($this->directory.'/database-*'));
        Process::assertDidntRun(fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === 'tar');
    }
}

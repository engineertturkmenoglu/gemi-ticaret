<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Exceptions\ImportRejected;
use App\Models\Document;
use Closure;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;

/**
 * Gives readers a local copy of a stored import file, whatever the documents disk is (local or S3),
 * after verifying it is the file that was uploaded.
 */
final readonly class ImportFiles
{
    public function __construct(private Filesystems $filesystems) {}

    /**
     * @template T
     *
     * @param  Closure(string): T  $work
     * @return T
     */
    public function withLocalCopy(Document $document, Closure $work): mixed
    {
        $stream = $this->filesystems->disk('documents')->readStream($document->storage_path);
        if (! is_resource($stream)) {
            throw new ImportRejected('file', 'imports.errors.unreadable');
        }

        $path = tempnam(sys_get_temp_dir(), 'import');
        $local = fopen((string) $path, 'wb');
        stream_copy_to_stream($stream, $local ?: throw new ImportRejected('file', 'imports.errors.unreadable'));
        fclose($local);
        fclose($stream);

        try {
            if (hash_file('sha256', (string) $path) !== $document->sha256) {
                throw new ImportRejected('file', 'imports.errors.integrity');
            }

            return $work((string) $path);
        } finally {
            @unlink((string) $path);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\DTOs\SanctionsMatch;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Services\NameMatcher;

/**
 * Screens against a list the operator supplies as a CSV export (OFAC SDN, the EU consolidated list, a customer's
 * own watch list). No credentials, no outbound call, no third party deciding what a company may trade — the
 * file is the authority and its digest is the version recorded with every screening.
 *
 * Columns: name, list, identifier, programme. Extra columns are ignored; a row without a name is skipped.
 */
final class FileSanctionsList implements SanctionsList
{
    /** @var list<array{name: string, list: string, identifier: string|null, programme: string|null}>|null */
    private ?array $entries = null;

    private ?string $version = null;

    public function __construct(
        private readonly NameMatcher $matcher,
        private readonly string $path,
    ) {}

    public function screen(string $name, array $identifiers = []): array
    {
        $wanted = array_values(array_filter(array_map(
            fn (string $identifier) => preg_replace('/\D/', '', $identifier),
            $identifiers,
        ), fn (?string $identifier) => $identifier !== null && $identifier !== ''));

        $matches = [];
        foreach ($this->entries() as $entry) {
            $reason = null;
            $entryIdentifier = $entry['identifier'] !== null ? preg_replace('/\D/', '', $entry['identifier']) : null;
            if ($entryIdentifier !== null && $entryIdentifier !== '' && in_array($entryIdentifier, $wanted, true)) {
                $reason = 'identifier';
            }
            $reason ??= $this->matcher->reason($name, $entry['name']);
            if ($reason === null) {
                continue;
            }

            $matches[] = new SanctionsMatch($entry['name'], $entry['list'], $reason, $entry['identifier'], $entry['programme']);
        }

        return $matches;
    }

    public function name(): string
    {
        return 'file';
    }

    public function version(): string
    {
        $this->entries();

        return (string) $this->version;
    }

    public function isConfigured(): bool
    {
        return trim($this->path) !== '' && is_readable($this->path);
    }

    /**
     * @return list<array{name: string, list: string, identifier: string|null, programme: string|null}>
     */
    private function entries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }
        if (! $this->isConfigured()) {
            throw IntegrationUnavailable::notConfigured($this->name());
        }

        $contents = @file_get_contents($this->path);
        if ($contents === false) {
            throw IntegrationUnavailable::unreadable($this->path);
        }
        $this->version = mb_substr(hash('sha256', $contents), 0, 12);

        $handle = fopen($this->path, 'rb');
        if ($handle === false) {
            throw IntegrationUnavailable::unreadable($this->path);
        }

        $header = fgetcsv($handle, escape: '');
        if ($header === false) {
            fclose($handle);
            throw IntegrationUnavailable::unreadable($this->path);
        }
        $columns = array_flip(array_map(fn ($value) => mb_strtolower(trim((string) $value)), $header));

        $entries = [];
        while (($row = fgetcsv($handle, escape: '')) !== false) {
            $value = function (string $column) use ($row, $columns): ?string {
                $index = $columns[$column] ?? null;
                $raw = $index !== null ? trim((string) ($row[$index] ?? '')) : '';

                return $raw === '' ? null : $raw;
            };

            $name = $value('name');
            if ($name === null) {
                continue;
            }
            $entries[] = [
                'name' => $name,
                'list' => $value('list') ?? 'unknown',
                'identifier' => $value('identifier'),
                'programme' => $value('programme'),
            ];
        }
        fclose($handle);

        return $this->entries = $entries;
    }
}

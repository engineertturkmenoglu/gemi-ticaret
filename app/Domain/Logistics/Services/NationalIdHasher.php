<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Services;

use Illuminate\Contracts\Config\Repository as Config;
use RuntimeException;

/**
 * Keyed hash of a national identity number: lets us detect the same driver twice without storing
 * the number (KVKK data minimisation). The key is company-independent but secret.
 */
final readonly class NationalIdHasher
{
    public function __construct(private Config $config) {}

    public function hash(string $nationalId): string
    {
        $key = (string) $this->config->get('app.key');
        if ($key === '') {
            throw new RuntimeException('APP_KEY is required to hash personal identifiers.');
        }

        return hash_hmac('sha256', 'national-id:'.$this->digits($nationalId), $key);
    }

    public function lastFour(string $nationalId): string
    {
        return substr($this->digits($nationalId), -4);
    }

    private function digits(string $nationalId): string
    {
        return (string) preg_replace('/\D/', '', $nationalId);
    }
}

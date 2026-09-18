<?php

declare(strict_types=1);

namespace App\Domain\Identity\ValueObjects;

/**
 * One page of settings, with enough words on the card to know whether it is the one you want.
 */
final readonly class SettingsSection
{
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $url,
        public string $group,
    ) {}
}

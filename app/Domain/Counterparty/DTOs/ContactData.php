<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\DTOs;

final readonly class ContactData
{
    public function __construct(
        public string $name,
        public ?string $position = null,
        public ?string $email = null,
        public ?string $phone = null,
        public bool $isPrimary = false,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

final readonly class CustomRoleData
{
    /**
     * @param  list<string>  $permissions
     */
    public function __construct(
        public string $name,
        public ?string $description,
        public array $permissions,
    ) {}
}

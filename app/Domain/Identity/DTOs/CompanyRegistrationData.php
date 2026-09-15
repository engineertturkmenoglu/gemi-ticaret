<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

final readonly class CompanyRegistrationData
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
        public string $companyName,
        public string $locale,
        public string $timezone,
    ) {}
}

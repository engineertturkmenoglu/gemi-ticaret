<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\DTOs;

use App\Domain\Counterparty\Enums\CounterpartyType;

final readonly class CounterpartyData
{
    /**
     * @param  list<CounterpartyType>  $types
     */
    public function __construct(
        public string $name,
        public array $types,
        public ?string $legalName = null,
        public ?string $countryCode = null,
        public ?string $taxNumber = null,
        public ?string $registrationNumber = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $website = null,
        public ?string $address = null,
        public ?string $notes = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'legal_name' => $this->legalName,
            'country_code' => $this->countryCode,
            'tax_number' => $this->taxNumber,
            'registration_number' => $this->registrationNumber,
            'email' => $this->email,
            'phone' => $this->phone,
            'website' => $this->website,
            'address' => $this->address,
            'notes' => $this->notes,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Counterparty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * company_id is stamped from TenantContext; create inside runForCompany().
 *
 * @extends Factory<Counterparty>
 */
class CounterpartyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'legal_name' => null,
            'country_code' => fake()->randomElement(['TR', 'IT', 'GR', 'DE', 'NL']),
            'tax_number' => (string) fake()->numerify('##########'),
            'email' => fake()->companyEmail(),
            'phone' => fake()->e164PhoneNumber(),
        ];
    }
}

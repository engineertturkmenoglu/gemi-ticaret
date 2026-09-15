<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(6)),
            'country_code' => 'TR',
            'status' => CompanyStatus::Active,
            'default_locale' => 'en',
            'default_timezone' => 'Europe/Istanbul',
            'reporting_currency' => 'USD',
            'mass_unit' => 't',
            'volume_unit' => 'm3',
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => CompanyStatus::Suspended]);
    }
}

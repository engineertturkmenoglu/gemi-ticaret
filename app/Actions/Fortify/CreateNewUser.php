<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Identity\Actions\RegisterCompany;
use App\Domain\Identity\DTOs\CompanyRegistrationData;
use App\Models\User;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(
        private readonly RegisterCompany $registerCompany,
        private readonly Config $config,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(array $input): User
    {
        /** @var array{name: string, email: string, password: string, company_name: string, timezone?: string|null} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'company_name' => ['required', 'string', 'max:150'],
            // Detected in the browser; only a default for the company, validated as an IANA identifier.
            'timezone' => ['nullable', 'string', 'timezone:all'],
        ])->validate();

        return ($this->registerCompany)(new CompanyRegistrationData(
            name: $validated['name'],
            email: $validated['email'],
            password: $validated['password'],
            companyName: $validated['company_name'],
            locale: app()->getLocale(),
            timezone: $validated['timezone'] ?? (string) $this->config->get('cargoflow.company_defaults.timezone'),
        ));
    }
}

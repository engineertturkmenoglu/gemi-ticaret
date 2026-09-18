<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Services;

use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * The address a company forwards documents to. The local part carries a secret token rather than the company
 * slug alone: an address that is easy to guess is an address anyone can post files to.
 */
final readonly class InboundAddress
{
    public function __construct(private TenantContext $tenant) {}

    public function isConfigured(): bool
    {
        return trim((string) config('cargoflow.integrations.inbound_domain')) !== ''
            && trim((string) config('cargoflow.integrations.inbound_secret')) !== '';
    }

    public function for(Company $company): ?string
    {
        if (! $this->isConfigured()) {
            return null;
        }

        return $company->slug.'.'.$this->token($company).'@'.trim((string) config('cargoflow.integrations.inbound_domain'));
    }

    /**
     * The company an address belongs to, or null when nothing matches. Matching is on the token alone: the
     * readable half is a convenience for humans and is never trusted.
     */
    public function companyFor(string $address): ?Company
    {
        $local = Str::before(Str::lower(trim($address)), '@');
        $token = Str::afterLast($local, '.');
        if (strlen($token) !== 32) {
            return null;
        }

        return $this->tenant->runAsSystem(fn () => Company::query()->where('inbound_token', $token)->first());
    }

    /**
     * Gives the company a token the first time one is asked for, and can rotate it later.
     */
    public function token(Company $company, bool $rotate = false): string
    {
        if ($company->inbound_token !== null && ! $rotate) {
            return $company->inbound_token;
        }

        $token = Str::lower(Str::random(32));
        $this->tenant->runAsSystem(function () use ($company, $token): void {
            $company->forceFill(['inbound_token' => $token])->save();
        });

        return $token;
    }
}

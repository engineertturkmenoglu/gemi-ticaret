<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Integrations\Actions\ScreenForSanctions;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Re-screens every active counterparty and vessel of every company. Lists change; a clean result from last
 * quarter is not a clean result today, and the record says which version answered.
 */
final class ScreenSanctionsCommand extends Command
{
    protected $signature = 'cargoflow:screen-sanctions {--company= : Only this company slug}';

    protected $description = 'Screen counterparties and vessels against the configured sanctions list';

    public function handle(TenantContext $tenant, ScreenForSanctions $screen, SanctionsList $list): int
    {
        if (! $list->isConfigured()) {
            $this->warn('No sanctions list is configured; nothing screened.');

            return self::SUCCESS;
        }

        $companies = $tenant->runAsSystem(fn () => Company::query()
            ->when($this->option('company'), fn ($q, string $slug) => $q->where('slug', $slug))
            ->orderBy('id')->get());

        $hits = 0;
        foreach ($companies as $company) {
            $tenant->runForCompany($company, function () use ($company, $screen, &$hits): void {
                $subjects = [...Counterparty::query()->active()->get()->all(), ...Vessel::query()->get()->all()];
                foreach ($subjects as $subject) {
                    try {
                        $screening = $screen($subject, null);
                    } catch (IntegrationUnavailable $failure) {
                        $this->warn($company->slug.': '.$failure->reasonKey);

                        return;
                    }
                    if ($screening->outcome === ScreeningOutcome::Hit) {
                        $hits++;
                        $this->line($company->slug.': '.$screening->screened_name.' — '.$screening->match_count.' match(es)');
                    }
                }
            });
        }

        $this->info($hits === 0 ? 'No matches.' : $hits.' name(s) matched and are waiting for review.');

        return self::SUCCESS;
    }
}

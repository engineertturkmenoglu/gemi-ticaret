<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Models\Company;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Re-detects anomalies of every non-terminal operation, company by company (time-based rules such as
 * overdue trips change without any new evidence).
 */
#[Signature('cargoflow:detect-anomalies')]
#[Description('Detect anomalies on open operations of all companies')]
final class DetectAnomaliesCommand extends Command
{
    public function handle(TenantContext $tenant, SyncAnomalies $sync): int
    {
        $companies = $tenant->runAsSystem(fn () => Company::query()->orderBy('id')->get());

        foreach ($companies as $company) {
            $tenant->runForCompany($company, function () use ($sync, $company): void {
                $operations = Operation::query()->get()->filter(fn (Operation $o) => ! $o->status->isTerminal());
                foreach ($operations as $operation) {
                    $counts = $sync($operation);
                    $this->line(sprintf('%s %s: %d active, %d new, %d resolved', $company->slug, $operation->reference, $counts['active'], $counts['created'], $counts['resolved']));
                }
            });
        }

        return self::SUCCESS;
    }
}

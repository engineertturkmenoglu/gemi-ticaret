<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Integrations\Actions\RefreshVesselPosition;
use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Company;
use App\Models\Operation;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Refreshes positions for the vessels on operations that are actually under way. A finished voyage does not
 * need watching, and someone else's API quota is not ours to spend on it.
 */
final class RefreshVesselPositionsCommand extends Command
{
    protected $signature = 'cargoflow:refresh-positions';

    protected $description = 'Fetch AIS positions for vessels on operations under way';

    public function handle(TenantContext $tenant, RefreshVesselPosition $refresh, VesselPositionProvider $provider): int
    {
        if (! $provider->isConfigured()) {
            $this->warn('No position provider is configured; nothing fetched.');

            return self::SUCCESS;
        }

        $companies = $tenant->runAsSystem(fn () => Company::query()->orderBy('id')->get());
        $fetched = 0;

        foreach ($companies as $company) {
            $tenant->runForCompany($company, function () use ($company, $refresh, &$fetched): void {
                $vesselIds = Operation::query()
                    ->whereIn('status', [OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging])
                    ->whereNotNull('vessel_id')->distinct()->pluck('vessel_id');

                foreach (Vessel::query()->whereIn('id', $vesselIds)->get() as $vessel) {
                    try {
                        $fetched += $refresh($vessel) !== null ? 1 : 0;
                    } catch (IntegrationUnavailable $failure) {
                        $this->warn($company->slug.' / '.$vessel->name.': '.$failure->reasonKey);
                    }
                }
            });
        }

        $this->info($fetched.' position(s) fetched.');

        return self::SUCCESS;
    }
}

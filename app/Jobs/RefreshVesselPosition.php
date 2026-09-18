<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Integrations\Actions\RefreshVesselPosition as RefreshAction;
use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\Company;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Asks where a vessel is, off the request. Dispatched when an IMO number is first recorded or changed, so the
 * position is already there when someone opens the vessel — and never at the cost of making them wait for a
 * third party while they save a form.
 *
 * The provider does the refusing: with none configured the job records that and stops.
 */
final class RefreshVesselPosition implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(
        private readonly int $companyId,
        private readonly int $vesselId,
    ) {}

    public function handle(TenantContext $tenant, RefreshAction $refresh, VesselPositionProvider $provider): void
    {
        if (! $provider->isConfigured()) {
            return;
        }

        $company = $tenant->runAsSystem(fn () => Company::query()->find($this->companyId));
        if ($company === null) {
            return;
        }

        $tenant->runForCompany($company, function () use ($refresh): void {
            $vessel = Vessel::query()->find($this->vesselId);
            if ($vessel === null) {
                return;
            }

            try {
                $refresh($vessel, null);
            } catch (IntegrationUnavailable) {
                // Already recorded in the integration log; a vessel with no position is not an error.
            }
        });
    }
}

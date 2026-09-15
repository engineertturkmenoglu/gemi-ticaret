<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Cases\Actions\SendClaimTimeBarAlerts;
use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cargoflow:time-bar-alerts')]
#[Description('Notify owners and claim managers about receivable claims approaching or past their time bar')]
final class SendTimeBarAlertsCommand extends Command
{
    public function handle(TenantContext $tenant, SendClaimTimeBarAlerts $alerts): int
    {
        foreach ($tenant->runAsSystem(fn () => Company::query()->orderBy('id')->get()) as $company) {
            $sent = $tenant->runForCompany($company, fn () => $alerts());
            $this->line(sprintf('%s: %d alert(s)', $company->slug, $sent));
        }

        return self::SUCCESS;
    }
}

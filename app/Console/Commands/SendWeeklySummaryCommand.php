<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Reporting\Actions\SendWeeklySummaries;
use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cargoflow:weekly-summary {--now : Send to every company now, regardless of its local Monday 07:00 and of an earlier send this week}')]
#[Description("E-mail last week's summary to each company's executive readers on Monday at 07:00 in the company's own time zone")]
final class SendWeeklySummaryCommand extends Command
{
    public function handle(TenantContext $tenant, SendWeeklySummaries $send): int
    {
        $now = CarbonImmutable::now('UTC');
        $force = (bool) $this->option('now');

        foreach ($tenant->runAsSystem(fn () => Company::query()->orderBy('id')->get()) as $company) {
            $sent = $tenant->runForCompany($company, fn () => $force || $send->isDue($now) ? $send($now, $force) : null);
            $this->line(sprintf('%s: %s', $company->slug, $sent === null ? 'not due' : $sent.' e-mail(s)'));
        }

        return self::SUCCESS;
    }
}

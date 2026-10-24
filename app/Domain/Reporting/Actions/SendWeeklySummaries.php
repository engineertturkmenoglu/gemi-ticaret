<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Actions;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Reporting\Mail\WeeklySummaryMail;
use App\Domain\Reporting\Services\WeeklySummaryReport;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * For the current company: the week that ended last Monday, sent once to every active member who holds the
 * executive view, each in their own language, with money only for those who may see money.
 *
 * Once per company and week: the scheduler runs hourly and a company is due at 07:00 on Monday in its own time
 * zone; a second run in the same week sends nothing unless forced.
 */
final readonly class SendWeeklySummaries
{
    public function __construct(
        private TenantContext $tenant,
        private WeeklySummaryReport $report,
    ) {}

    public function isDue(CarbonImmutable $now): bool
    {
        $local = $now->setTimezone(new DateTimeZone($this->tenant->requireCompany()->default_timezone));

        return $local->isMonday() && $local->hour === 7;
    }

    /**
     * @return int the number of e-mails sent
     */
    public function __invoke(CarbonImmutable $now, bool $force = false): int
    {
        $company = $this->tenant->requireCompany();
        [$from] = WeeklySummaryReport::lastWeek($now, new DateTimeZone($company->default_timezone));

        $recipients = $this->recipients();
        if ($recipients === []) {
            return 0;
        }

        $key = sprintf('weekly-summary:%d:%s', $company->id, $from->toDateString());
        if (! $force && ! Cache::add($key, true, now()->addDays(8))) {
            return 0;
        }

        $summary = $this->report->for($company, $now);
        foreach ($recipients as $user) {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $showMoney = $user->can(Permission::FinanceView->value);
            Mail::to($user)->locale($user->locale ?? $company->default_locale)
                ->send(new WeeklySummaryMail($summary, $user->name, $showMoney));
        }

        return count($recipients);
    }

    /**
     * Active members holding the executive view, read for this company's roles.
     *
     * @return list<User>
     */
    private function recipients(): array
    {
        return array_values(CompanyMembership::query()->where('status', MembershipStatus::Active)->with('user')->get()
            ->map(fn (CompanyMembership $membership) => $membership->user)->filter()
            ->filter(function (User $user): bool {
                $user->unsetRelation('roles')->unsetRelation('permissions');

                return $user->can(Permission::DashboardExecutive->value);
            })->values()->all());
    }
}

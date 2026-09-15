<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Notifications\ClaimTimeBarNotification;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\CaseFile;
use App\Models\ClaimTimeBarAlert;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Notification;

/**
 * For the current company: alert once per threshold (30, 14, 7, 3, 1, 0 days before, and when missed) about receivable
 * claims not yet submitted. Recipients: the case owner if still an active member, otherwise everyone who manages claims.
 * Only the tightest threshold reached is sent, so a missed run never floods inboxes.
 */
final readonly class SendClaimTimeBarAlerts
{
    public const array THRESHOLDS = [0, 1, 3, 7, 14, 30];

    public function __construct(
        private TenantContext $tenant,
        private CaseCalendar $calendar,
    ) {}

    public function __invoke(): int
    {
        $company = $this->tenant->requireCompany();
        $today = CarbonImmutable::parse($this->calendar->today()->toDateString(), 'UTC');
        $sent = 0;

        $cases = CaseFile::query()->where('direction', ClaimDirection::Receivable)
            ->whereIn('status', [CaseStatus::Open, CaseStatus::EvidenceGathering])
            ->whereNotNull('time_bar_on')->where('time_bar_on', '<=', $today->addDays(max(self::THRESHOLDS))->toDateString())
            ->with('owner')->get();

        foreach ($cases as $case) {
            /** @var CarbonImmutable $timeBar */
            $timeBar = $case->time_bar_on;
            $days = (int) $today->diffInDays($timeBar, false);
            $threshold = $days < 0 ? -1 : (int) collect(self::THRESHOLDS)->first(fn (int $t) => $days <= $t, max(self::THRESHOLDS));

            if (ClaimTimeBarAlert::query()->where('case_file_id', $case->id)->where('threshold_days', $threshold)->where('time_bar_on', $timeBar->toDateString())->exists()) {
                continue;
            }

            $recipients = $this->recipients($case);
            if ($recipients !== []) {
                Notification::send($recipients, new ClaimTimeBarNotification(
                    $company->id, $company->name, $case->ulid, $case->reference, $case->title, $timeBar->format('d.m.Y'), $days, route('cases.show', $case),
                ));
            }

            $alert = new ClaimTimeBarAlert;
            $alert->forceFill(['case_file_id' => $case->id, 'threshold_days' => $threshold, 'time_bar_on' => $timeBar->toDateString(), 'recipients' => count($recipients)])->save();
            $sent++;
        }

        return $sent;
    }

    /**
     * @return list<User>
     */
    private function recipients(CaseFile $case): array
    {
        $members = CompanyMembership::query()->where('status', MembershipStatus::Active)->with('user')->get()->map(fn (CompanyMembership $m) => $m->user)->filter()->values();
        $owner = $case->owner !== null ? $members->first(fn (User $u) => $u->id === $case->owner_user_id) : null;
        if ($owner !== null) {
            return [$owner];
        }

        return array_values($members->filter(function (User $user): bool {
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $user->can(Permission::ClaimsManage->value) || $user->can(Permission::CasesManage->value);
        })->all());
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Services;

use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Laytime\Enums\LaytimeSegmentKind as Kind;
use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\ValueObjects\LaytimeInputs;
use App\Domain\Laytime\ValueObjects\LaytimePeriod;
use App\Domain\Laytime\ValueObjects\LaytimeResult;
use App\Domain\Laytime\ValueObjects\LaytimeSegment;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Rules-based laytime (pure, minute resolution):
 *
 *  1. Laytime commences when the notice time after NOR tendered has run, or at commencement of cargo work
 *     if that is earlier (time actually used counts). Without a NOR, at commencement.
 *  2. It runs until completion of cargo (or now, provisionally).
 *  3. Until laytime is used up, time is excepted when an excluded statement-of-facts period covers it, or when
 *     the basis excepts the local calendar day: SHEX / SHEXEIU Sundays and holidays, SSHEX also Saturdays,
 *     SHEXUU Sundays and holidays only while work is stopped (time used counts).
 *  4. Once laytime has expired every minute counts as demurrage ("once on demurrage, always on demurrage").
 *  5. Demurrage = demurrage minutes ÷ 1,440 × rate per day; despatch (final calculations only) = laytime saved
 *     ÷ 1,440 × despatch rate per day.
 */
final class LaytimeCalculator
{
    public const string VERSION = 'laytime@1';

    public function calculate(LaytimeInputs $in): LaytimeResult
    {
        $notes = [];
        $start = $this->commencement($in, $notes);
        $end = $in->completedAt ?? $in->now;
        $stage = $in->completedAt !== null ? ReconciliationStage::Final : ReconciliationStage::Provisional;
        $allowed = $in->allowance->minutes();

        if ($in->basis !== LaytimeBasis::Shinc && $in->holidays === []) {
            $notes[] = 'holidays_not_configured';
        }
        if ($in->basis === LaytimeBasis::Shex) {
            $notes[] = 'shex_even_if_used';
        }

        $windowStart = $in->norTenderedAt !== null && $in->norTenderedAt->lessThan($start) ? $in->norTenderedAt : $start;
        $segments = [];
        $counted = 0;
        $excepted = 0;
        $expiredAt = null;

        if ($end->greaterThan($windowStart)) {
            $points = $this->breakpoints($in, $windowStart, $start, $end);
            for ($i = 0, $n = count($points) - 1; $i < $n; $i++) {
                [$a, $b] = [$points[$i], $points[$i + 1]];

                if ($b->lessThanOrEqualTo($start)) {
                    $segments[] = new LaytimeSegment($a, $b, Kind::BeforeLaytime);

                    continue;
                }
                if ($expiredAt !== null) {
                    $segments[] = new LaytimeSegment($a, $b, Kind::Demurrage);

                    continue;
                }

                $reasons = $this->exceptions($in, $a, $b);
                $length = (int) $a->diffInMinutes($b);
                if ($reasons !== []) {
                    $segments[] = new LaytimeSegment($a, $b, Kind::Excepted, $reasons);
                    $excepted += $length;

                    continue;
                }

                $left = $allowed - $counted;
                if ($length < $left) {
                    $segments[] = new LaytimeSegment($a, $b, Kind::Counting);
                    $counted += $length;

                    continue;
                }

                $expiry = $a->addMinutes($left);
                if ($left > 0) {
                    $segments[] = new LaytimeSegment($a, $expiry, Kind::Counting);
                }
                $counted = $allowed;
                $expiredAt = $expiry;
                if ($expiry->lessThan($b)) {
                    $segments[] = new LaytimeSegment($expiry, $b, Kind::Demurrage);
                }
            }
        }

        $segments = $this->merge($segments);
        $demurrageMinutes = array_sum(array_map(fn (LaytimeSegment $s) => $s->kind === Kind::Demurrage ? $s->minutes() : 0, $segments));
        $remaining = $allowed - $counted;
        $despatchMinutes = $stage === ReconciliationStage::Final && $expiredAt === null ? $remaining : 0;

        if ($demurrageMinutes > 0 && $in->demurrageRatePerDay === null) {
            $notes[] = 'no_demurrage_rate';
        }
        if ($despatchMinutes > 0 && $in->despatchRatePerDay === null) {
            $notes[] = 'no_despatch_rate';
        }

        return new LaytimeResult(
            engineVersion: self::VERSION,
            stage: $stage,
            laytimeCommencedAt: $start,
            endedAt: $end,
            allowedMinutes: $allowed,
            usedMinutes: $counted,
            exceptedMinutes: $excepted,
            remainingMinutes: $remaining,
            laytimeExpiredAt: $expiredAt,
            demurrageMinutes: $demurrageMinutes,
            despatchMinutes: $despatchMinutes,
            demurrage: $in->demurrageRatePerDay !== null ? $this->value($in->demurrageRatePerDay, $demurrageMinutes) : null,
            despatch: $in->despatchRatePerDay !== null ? $this->value($in->despatchRatePerDay, $despatchMinutes) : null,
            confidence: $in->confidences === [] ? DataConfidence::Calculated : DataConfidence::weakest($in->confidences),
            segments: $segments,
            notes: array_values(array_unique($notes)),
            inputHash: $in->hash(self::VERSION),
        );
    }

    /**
     * @param  list<string>  $notes
     */
    private function commencement(LaytimeInputs $in, array &$notes): CarbonImmutable
    {
        if ($in->norTenderedAt === null && $in->commencedAt === null) {
            throw new LaytimeNotPossible(['nor_or_commencement']);
        }

        if ($in->norTenderedAt === null) {
            $notes[] = 'no_nor_commenced_at_work';

            return $in->commencedAt ?? $in->now;
        }

        $noticeEnd = $in->norTenderedAt->addHours($in->noticeHours);
        if ($in->commencedAt !== null && $in->commencedAt->lessThan($noticeEnd)) {
            $notes[] = 'work_before_notice_expired';

            return $in->commencedAt;
        }

        return $noticeEnd;
    }

    /**
     * Segment boundaries: window ends, laytime start, period edges and — for bases with calendar
     * exceptions — local midnights (DST-safe: computed in the port's zone).
     *
     * @return list<CarbonImmutable>
     */
    private function breakpoints(LaytimeInputs $in, CarbonImmutable $windowStart, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $points = [$windowStart, $start, $end];
        foreach ($in->periods as $period) {
            foreach ([$period->from, $period->to] as $edge) {
                if ($edge->greaterThan($windowStart) && $edge->lessThan($end)) {
                    $points[] = $edge;
                }
            }
        }

        if ($in->basis !== LaytimeBasis::Shinc) {
            $day = $windowStart->setTimezone($in->zone)->startOfDay()->addDay();
            while ($day->lessThan($end)) {
                $points[] = $day->utc();
                $day = $day->addDay();
            }
        }

        $unique = [];
        foreach ($points as $point) {
            $utc = $point->utc();
            if ($utc->greaterThanOrEqualTo($windowStart) && $utc->lessThanOrEqualTo($end)) {
                $unique[$utc->getTimestamp()] = $utc;
            }
        }
        ksort($unique);

        return array_values($unique);
    }

    /**
     * @return list<string>
     */
    private function exceptions(LaytimeInputs $in, CarbonImmutable $a, CarbonImmutable $b): array
    {
        $reasons = [];
        foreach ($in->periods as $period) {
            if ($period->effect === LaytimeEffect::Excluded && $period->covers($a, $b) && ! in_array($period->code, $reasons, true)) {
                $reasons[] = $period->code;
            }
        }

        $calendar = $this->calendarReason($in, $a);
        if ($calendar !== null) {
            $used = $in->basis === LaytimeBasis::Shexuu
                && array_filter($in->periods, fn (LaytimePeriod $p) => $p->covers($a, $b)) === [];
            if (! $used) {
                $reasons[] = $calendar;
            }
        }

        return $reasons;
    }

    private function calendarReason(LaytimeInputs $in, CarbonImmutable $at): ?string
    {
        if ($in->basis === LaytimeBasis::Shinc) {
            return null;
        }

        $local = $at->setTimezone($in->zone);
        if (in_array($local->format('Y-m-d'), $in->holidays, true)) {
            return 'holiday';
        }

        return match (true) {
            $local->isSunday() => 'sunday',
            $local->isSaturday() && $in->basis === LaytimeBasis::Sshex => 'saturday',
            default => null,
        };
    }

    /**
     * @param  list<LaytimeSegment>  $segments
     * @return list<LaytimeSegment>
     */
    private function merge(array $segments): array
    {
        $merged = [];
        foreach ($segments as $segment) {
            $last = $merged[count($merged) - 1] ?? null;
            if ($last !== null && $last->kind === $segment->kind && $last->reasons === $segment->reasons && $last->to->equalTo($segment->from)) {
                $merged[count($merged) - 1] = new LaytimeSegment($last->from, $segment->to, $last->kind, $last->reasons);

                continue;
            }
            $merged[] = $segment;
        }

        return array_values($merged);
    }

    private function value(Money $ratePerDay, int $minutes): Money
    {
        return Money::of($ratePerDay->amount->multipliedBy($minutes)->dividedBy(1440, Money::SCALE, RoundingMode::HalfUp), $ratePerDay->currency);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\CaseFile;
use App\Models\LaytimeCalculation;
use App\Models\SofEventType;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Where time in port turned into money, and how much of it came back.
 *
 * Laytime: the latest saved calculation of each port call in the window, read in the direction its contract
 * sets — under a charter party or purchase we pay demurrage and earn despatch, under a sale the buyer pays us
 * and we owe the despatch. Lost time: the statement-of-facts periods behind it, by cause and by whether laytime
 * counted them. Claims: detected → claimed → agreed → recovered for each direction, with what was written off,
 * what the time bar took and how long a recovery took. Money only for a reader who may see it.
 *
 * @phpstan-type Funnel array{count: int, open: int, detected: Money|null, claimed: Money|null, agreed: Money|null, recovered: Money|null, writtenOff: Money|null, writtenOffCount: int, timeBarred: Money|null, timeBarredCount: int, settledCount: int, settleDays: int, averageDays: int|null, recoveryPct: BigDecimal|null}
 */
final readonly class DemurrageClaimsReport
{
    public function __construct(
        private ConnectionInterface $db,
        private MoneyConverter $converter,
        private CaseCalendar $calendar,
        private TimezoneResolver $timezones,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{
     *     window: ReportWindow, from: CarbonImmutable|null, to: CarbonImmutable, currency: string, withMoney: bool, unconverted: int,
     *     calls: list<array{calculation: LaytimeCalculation, port: string, weReceive: bool, demurrageMinutes: int, despatchMinutes: int, demurrage: Money|null, despatch: Money|null}>,
     *     ports: list<array{port: string, calls: int, demurrageMinutes: int, payable: Money|null, receivable: Money|null}>,
     *     laytime: array{demurragePaid: Money|null, demurrageEarned: Money|null, despatchEarned: Money|null, despatchOwed: Money|null, minutesOnDemurrage: int},
     *     causes: list<array{type: SofEventType, events: int, minutes: int, counts: bool}>,
     *     claims: array{receivable: Funnel, payable: Funnel},
     *     byType: list<array{type: CaseType, count: int, claimed: Money|null, recovered: Money|null}>
     * }
     */
    public function for(ReportWindow $window, bool $withMoney, ?CarbonImmutable $now = null): array
    {
        $company = $this->tenant->requireCompany();
        $currency = $company->reporting_currency;
        $now ??= CarbonImmutable::now('UTC');
        [$from, $to] = $window->bounds($now, $this->timezones->forViewer(null, $company));
        $unconverted = 0;
        $zero = Money::zero($currency);

        $convert = function (?Money $money, CarbonImmutable $on, ?ExchangeRate $booked) use ($currency, $withMoney, &$unconverted): ?Money {
            if (! $withMoney || $money === null) {
                return null;
            }
            $converted = $this->converter->tryConvertBooked($money, $booked, $currency, $on);
            if ($converted === null) {
                $unconverted++;
            }

            return $converted?->converted;
        };

        // The latest saved calculation of each port call that ended in the window.
        $calculations = LaytimeCalculation::query()
            ->when($from, fn ($q, CarbonImmutable $start) => $q->where('ended_at', '>=', $start))
            ->where('ended_at', '<', $to)
            ->with(['contract:id,contract_type', 'operation.vessel:id,name', 'operation.loadPort:id,unlocode', 'operation.dischargePort:id,unlocode'])
            ->orderByDesc('id')->get()
            ->unique(fn (LaytimeCalculation $c): string => $c->operation_id.'|'.$c->port_side->value)
            ->sortByDesc(fn (LaytimeCalculation $c): int => $c->ended_at->getTimestamp())
            ->values();

        $calls = [];
        $ports = [];
        $laytime = ['demurragePaid' => $zero, 'demurrageEarned' => $zero, 'despatchEarned' => $zero, 'despatchOwed' => $zero, 'minutesOnDemurrage' => 0];
        foreach ($calculations as $calculation) {
            $weReceive = $calculation->contract?->contract_type === ContractType::Sales;
            $port = (string) $calculation->operation->portFor($calculation->port_side)->unlocode;
            $demurrage = $calculation->demurrage_minutes > 0 ? $convert($calculation->demurrage(), $calculation->ended_at, $calculation->bookedRate()) : null;
            $despatch = $calculation->despatch_minutes > 0 ? $convert($calculation->despatch(), $calculation->ended_at, $calculation->bookedRate()) : null;

            $calls[] = [
                'calculation' => $calculation,
                'port' => $port,
                'weReceive' => $weReceive,
                'demurrageMinutes' => $calculation->demurrage_minutes,
                'despatchMinutes' => $calculation->despatch_minutes,
                'demurrage' => $demurrage,
                'despatch' => $despatch,
            ];

            $laytime['minutesOnDemurrage'] += $calculation->demurrage_minutes;
            if ($demurrage !== null) {
                $weReceive ? $laytime['demurrageEarned'] = $laytime['demurrageEarned']->plus($demurrage) : $laytime['demurragePaid'] = $laytime['demurragePaid']->plus($demurrage);
            }
            if ($despatch !== null) {
                $weReceive ? $laytime['despatchOwed'] = $laytime['despatchOwed']->plus($despatch) : $laytime['despatchEarned'] = $laytime['despatchEarned']->plus($despatch);
            }

            $ports[$port] ??= ['port' => $port, 'calls' => 0, 'demurrageMinutes' => 0, 'payable' => $zero, 'receivable' => $zero];
            $ports[$port]['calls']++;
            $ports[$port]['demurrageMinutes'] += $calculation->demurrage_minutes;
            if ($demurrage !== null) {
                $ports[$port][$weReceive ? 'receivable' : 'payable'] = $ports[$port][$weReceive ? 'receivable' : 'payable']->plus($demurrage);
            }
        }
        $ports = array_values($ports);
        usort($ports, fn (array $a, array $b): int => $b['demurrageMinutes'] <=> $a['demurrageMinutes']);
        if (! $withMoney) {
            $laytime = ['demurragePaid' => null, 'demurrageEarned' => null, 'despatchEarned' => null, 'despatchOwed' => null, 'minutesOnDemurrage' => $laytime['minutesOnDemurrage']];
            $ports = array_map(fn (array $p): array => [...$p, 'payable' => null, 'receivable' => null], $ports);
        }

        return [
            'window' => $window,
            'from' => $from,
            'to' => $to,
            'currency' => $currency,
            'withMoney' => $withMoney,
            'calls' => $calls,
            'ports' => $ports,
            'laytime' => $laytime,
            'causes' => $this->causes($company->id, $from, $to),
            ...$this->claims($from, $to, $convert, $withMoney, $currency),
            'unconverted' => $unconverted,
        ];
    }

    /**
     * Time the statement of facts records outside cargo work — waiting, weather, breakdowns, surveys — summed by
     * cause, and whether laytime counted it against the ship.
     *
     * @return list<array{type: SofEventType, events: int, minutes: int, counts: bool}>
     */
    private function causes(int $companyId, ?CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $this->db->table('sof_events as e')
            ->join('sof_event_types as t', 't.id', '=', 'e.sof_event_type_id')
            ->where('e.company_id', $companyId)
            ->whereNull('e.deleted_at')
            ->whereNotNull('e.ended_at')
            ->where('t.is_period', true)
            ->where('t.category', '!=', SofCategory::CargoOperation->value)
            ->when($from, fn ($q, CarbonImmutable $start) => $q->where('e.occurred_at', '>=', $start))
            ->where('e.occurred_at', '<', $to)
            ->groupBy('e.sof_event_type_id')
            ->selectRaw('e.sof_event_type_id, count(*) as events, sum(timestampdiff(minute, e.occurred_at, e.ended_at)) as minutes')
            ->orderByDesc('minutes')
            ->get();

        $types = SofEventType::query()->withoutGlobalScopes()->whereIn('id', $rows->pluck('sof_event_type_id'))->get()->keyBy('id');
        $causes = [];
        foreach ($rows as $row) {
            $type = $types->get($row->sof_event_type_id);
            if ($type instanceof SofEventType) {
                $causes[] = ['type' => $type, 'events' => (int) $row->events, 'minutes' => (int) $row->minutes, 'counts' => $type->laytime_effect === LaytimeEffect::Counts];
            }
        }

        return $causes;
    }

    /**
     * @param  callable(?Money, CarbonImmutable, ?ExchangeRate): ?Money  $convert
     * @return array{claims: array{receivable: Funnel, payable: Funnel}, byType: list<array{type: CaseType, count: int, claimed: Money|null, recovered: Money|null}>}
     */
    private function claims(?CarbonImmutable $from, CarbonImmutable $to, callable $convert, bool $withMoney, string $currency): array
    {
        $today = $this->calendar->today();
        $cases = CaseFile::query()
            ->when($from, fn ($q, CarbonImmutable $start) => $q->where('created_at', '>=', $start))
            ->where('created_at', '<=', $to)
            ->get();

        $zero = $withMoney ? Money::zero($currency) : null;
        $add = fn (?Money $sum, ?Money $amount): ?Money => $sum !== null && $amount !== null ? $sum->plus($amount) : $sum;
        /** @var array<string, Funnel> $funnel */
        $funnel = [ClaimDirection::Receivable->value => $this->blankFunnel($zero), ClaimDirection::Payable->value => $this->blankFunnel($zero)];
        $byType = [];

        foreach ($cases as $case) {
            $f = &$funnel[$case->direction->value];
            $on = $case->submitted_at ?? $case->created_at ?? $today;
            $rate = $case->bookedRate();
            $claimed = $convert($case->claimed(), $on, $rate);
            $recovered = $case->recovered()->amount->isPositive() ? $convert($case->recovered(), $on, $rate) : ($withMoney ? Money::zero($currency) : null);

            $f['count']++;
            $f['detected'] = $add($f['detected'], $convert($case->detected(), $on, $rate));
            $f['claimed'] = $add($f['claimed'], $claimed);
            $f['agreed'] = $add($f['agreed'], $convert($case->agreed(), $on, $rate));
            $f['recovered'] = $add($f['recovered'], $recovered);

            if (! in_array($case->status, [CaseStatus::Recovered, CaseStatus::WrittenOff], true)) {
                $f['open']++;
            }
            if ($case->status === CaseStatus::WrittenOff) {
                $f['writtenOffCount']++;
                $f['writtenOff'] = $add($f['writtenOff'], $claimed ?? $convert($case->detected(), $on, $rate));
            }
            // A receivable claim not submitted before its time bar is lost, whatever happens to it afterwards.
            $barred = $case->direction === ClaimDirection::Receivable && $case->time_bar_on !== null && $case->status !== CaseStatus::Recovered
                && $case->time_bar_on->lessThan($today) && ($case->submitted_at === null || $case->submitted_at->greaterThan($case->time_bar_on->endOfDay()));
            if ($barred) {
                $f['timeBarredCount']++;
                $f['timeBarred'] = $add($f['timeBarred'], $claimed ?? $convert($case->detected(), $on, $rate));
            }
            if ($case->status === CaseStatus::Recovered && $case->closed_at !== null && $case->created_at !== null) {
                $f['settledCount']++;
                $f['settleDays'] += (int) $case->created_at->diffInDays($case->closed_at);
            }
            unset($f);

            if ($case->direction === ClaimDirection::Receivable) {
                $byType[$case->type->value] ??= ['type' => $case->type, 'count' => 0, 'claimed' => $zero, 'recovered' => $zero];
                $byType[$case->type->value]['count']++;
                $byType[$case->type->value]['claimed'] = $add($byType[$case->type->value]['claimed'], $claimed);
                $byType[$case->type->value]['recovered'] = $add($byType[$case->type->value]['recovered'], $recovered);
            }
        }

        foreach ($funnel as $direction => $f) {
            $funnel[$direction]['averageDays'] = $f['settledCount'] > 0 ? intdiv($f['settleDays'], $f['settledCount']) : null;
            $funnel[$direction]['recoveryPct'] = $f['claimed'] instanceof Money && $f['recovered'] instanceof Money && $f['claimed']->amount->isPositive()
                ? $f['recovered']->amount->multipliedBy(100)->dividedBy($f['claimed']->amount, 1, RoundingMode::HalfUp)
                : null;
        }

        $byType = array_values($byType);
        usort($byType, fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return ['claims' => ['receivable' => $funnel[ClaimDirection::Receivable->value], 'payable' => $funnel[ClaimDirection::Payable->value]], 'byType' => $byType];
    }

    /**
     * @return Funnel
     */
    private function blankFunnel(?Money $zero): array
    {
        return [
            'count' => 0, 'open' => 0, 'detected' => $zero, 'claimed' => $zero, 'agreed' => $zero, 'recovered' => $zero,
            'writtenOff' => $zero, 'writtenOffCount' => 0, 'timeBarred' => $zero, 'timeBarredCount' => 0,
            'settledCount' => 0, 'settleDays' => 0, 'averageDays' => null, 'recoveryPct' => null,
        ];
    }

    /**
     * Hours from minutes, to one decimal, for a reader.
     */
    public static function hours(int $minutes): string
    {
        return (string) BigDecimal::of($minutes)->dividedBy(60, 1, RoundingMode::HalfUp);
    }
}

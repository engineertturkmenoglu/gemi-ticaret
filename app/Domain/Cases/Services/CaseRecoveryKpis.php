<?php

declare(strict_types=1);

namespace App\Domain\Cases\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Money\ValueObjects\Money;
use App\Models\CaseFile;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * "Detected → claimed → recovered" per currency (no FX conversion: amounts in different currencies are
 * never added together).
 */
final class CaseRecoveryKpis
{
    /**
     * @return list<array{currency: string, direction: ClaimDirection, agreed: Money, cases: int, open: int, detected: Money, claimed: Money, recovered: Money, written_off: Money, recovery_rate: BigDecimal|null}>
     */
    public function summary(?int $operationId = null): array
    {
        $rows = CaseFile::query()
            ->when($operationId, fn ($q, int $id) => $q->where('operation_id', $id))
            ->toBase()
            ->selectRaw('currency, direction, count(*) as cases')
            ->selectRaw('sum(case when status not in (?, ?) then 1 else 0 end) as open_cases', [CaseStatus::Recovered->value, CaseStatus::WrittenOff->value])
            ->selectRaw('coalesce(sum(amount_detected), 0) as detected, coalesce(sum(amount_claimed), 0) as claimed, coalesce(sum(amount_agreed), 0) as agreed, coalesce(sum(amount_recovered), 0) as recovered')
            ->selectRaw('coalesce(sum(case when status = ? then coalesce(amount_claimed, 0) - amount_recovered else 0 end), 0) as written_off', [CaseStatus::WrittenOff->value])
            ->groupBy('currency', 'direction')->orderBy('direction')->orderBy('currency')->get();

        return array_values($rows->map(function (object $row): array {
            $currency = (string) $row->currency;
            $claimed = BigDecimal::of((string) $row->claimed);
            $recovered = BigDecimal::of((string) $row->recovered);

            return [
                'currency' => $currency,
                'direction' => ClaimDirection::from((string) $row->direction),
                'agreed' => Money::of((string) $row->agreed, $currency, RoundingMode::HalfUp),
                'cases' => (int) $row->cases,
                'open' => (int) $row->open_cases,
                'detected' => Money::of((string) $row->detected, $currency, RoundingMode::HalfUp),
                'claimed' => Money::of($claimed, $currency, RoundingMode::HalfUp),
                'recovered' => Money::of($recovered, $currency, RoundingMode::HalfUp),
                'written_off' => Money::of(BigDecimal::max(BigDecimal::of((string) $row->written_off), BigDecimal::zero()), $currency, RoundingMode::HalfUp),
                'recovery_rate' => $claimed->isPositive() ? $recovered->multipliedBy(100)->dividedBy($claimed, 1, RoundingMode::HalfUp) : null,
            ];
        })->all());
    }
}

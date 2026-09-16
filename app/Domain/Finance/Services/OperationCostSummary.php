<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Cost;
use App\Models\Operation;
use Illuminate\Support\Collection;

/**
 * Cost lines of an operation grouped by category, in their own currency and — where a rate of the day exists —
 * converted to the reporting currency. Lines without a rate are listed so nobody silently ignores them.
 */
final readonly class OperationCostSummary
{
    public function __construct(private MoneyConverter $converter) {}

    /**
     * @return array{
     *     lines: Collection<int, Cost>,
     *     byCategory: list<array{category: CostCategory, currencies: array<string, string>, converted: Money|null}>,
     *     totalConverted: Money,
     *     unconverted: list<Cost>,
     *     currency: string
     * }
     */
    public function for(Operation $operation, string $reportingCurrency): array
    {
        $lines = Cost::query()->where('operation_id', $operation->id)->with(['counterparty:id,name', 'sourceRecord'])
            ->orderBy('category')->orderBy('incurred_on')->get();

        $byCategory = [];
        $total = Money::zero($reportingCurrency);
        $unconverted = [];

        foreach ($lines->groupBy(fn (Cost $cost) => $cost->category->value) as $categoryValue => $group) {
            $currencies = [];
            $converted = Money::zero($reportingCurrency);
            $complete = true;

            foreach ($group as $cost) {
                $currencies[$cost->currency] = Money::of($currencies[$cost->currency] ?? '0', $cost->currency)->plus($cost->money())->toStorage();
                $inReporting = $this->converter->tryConvert($cost->money(), $reportingCurrency, $cost->incurred_on);
                if ($inReporting === null) {
                    $complete = false;
                    $unconverted[] = $cost;

                    continue;
                }
                $converted = $converted->plus($inReporting->converted);
            }

            $category = CostCategory::from((string) $categoryValue);
            $byCategory[] = ['category' => $category, 'currencies' => $currencies, 'converted' => $complete ? $converted : null];
            if ($complete) {
                $total = $category->isCredit() ? $total->minus($converted) : $total->plus($converted);
            }
        }

        return ['lines' => $lines, 'byCategory' => $byCategory, 'totalConverted' => $total, 'unconverted' => $unconverted, 'currency' => $reportingCurrency];
    }
}

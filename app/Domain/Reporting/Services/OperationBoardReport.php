<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Models\Anomaly;
use App\Models\Operation;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The owner's board of open operations: each ship under way with how far her discharge has come, when
 * it should finish, what is wrong with it and what her laytime is costing — then the ones waiting to
 * start. Every figure is read through the same progress service the operation's own screen uses, so the
 * board can never disagree with it.
 */
final readonly class OperationBoardReport
{
    private const array UNDER_WAY = [OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging];

    public function __construct(private OperationProgressReport $progress) {}

    /**
     * @return list<array{operation: Operation, underWay: bool, progressPct: ?BigDecimal, estimatedCompletion: ?CarbonImmutable, behindRate: bool, exceptions: int, demurrage: ?Money}>
     */
    public function rows(int $limit = 8, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');

        $operations = Operation::query()->open()
            ->whereNotIn('status', [OperationStatus::Completed, OperationStatus::Reconciled])
            ->with(['vessel:id,ulid,name', 'commodity', 'loadPort:id,unlocode', 'dischargePort:id,unlocode,timezone'])
            // Ships under way before those waiting; within each, the soonest first.
            ->orderByRaw('status in (?, ?, ?) desc', array_map(fn (OperationStatus $s): string => $s->value, self::UNDER_WAY))
            ->orderBy('eta_sort')->orderByDesc('id')
            ->limit($limit)->get();

        // Open exceptions for every row in one query, the ones waiting to start included.
        $exceptions = Anomaly::query()->active()->whereIn('operation_id', $operations->modelKeys())->toBase()
            ->selectRaw('operation_id, count(*) as total')->groupBy('operation_id')->pluck('total', 'operation_id');

        $rows = [];
        foreach ($operations as $operation) {
            $underWay = in_array($operation->status, self::UNDER_WAY, true);
            $progress = $underWay ? $this->progress->for($operation, $now) : null;
            $demurrage = $progress?->laytime?->demurrage;

            $rows[] = [
                'operation' => $operation,
                'underWay' => $underWay,
                'progressPct' => $progress?->progressPct,
                'estimatedCompletion' => $progress?->estimatedCompletion,
                'behindRate' => $progress?->isBehindRequiredRate() ?? false,
                'exceptions' => (int) ($exceptions[$operation->id] ?? 0),
                'demurrage' => $demurrage !== null && $demurrage->amount->isPositive() ? $demurrage : null,
            ];
        }

        return $rows;
    }
}

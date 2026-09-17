<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Intelligence\ValueObjects\Fact;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Time\Services\DisplayTime;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;

/**
 * The deterministic picture of one operation, flattened into citable facts: identity, progress, quantity
 * reconciliation, laytime, exceptions, claims and the result. Nothing here is computed for the model — every
 * figure comes from the same services the screens use, so an explanation can never disagree with a screen.
 *
 * Figures that do not exist are included as gaps, so the answer states them as missing.
 */
final readonly class OperationFactPack
{
    public function __construct(
        private OperationProgressReport $progressReport,
        private OperationPnl $pnl,
        private QuantityFormatter $quantities,
        private DisplayTime $time,
        private TenantContext $tenant,
    ) {}

    public function for(Operation $operation): FactPack
    {
        $operation->loadMissing(['vessel', 'commodity', 'loadPort', 'dischargePort']);
        $progress = $this->progressReport->for($operation);
        $currency = $this->tenant->requireCompany()->reporting_currency;
        $pnl = $this->pnl->for($operation, $currency);

        /** @var list<array{string, string, string|null, DataConfidence|null, string|null}> $rows */
        $rows = [];
        $add = function (string $key, string $label, ?string $value, $confidence = null, ?string $note = null) use (&$rows): void {
            $rows[] = [$key, $label, $value, $confidence, $note];
        };

        // Identity
        $add('operation.reference', 'Operation', $operation->reference.' — '.($operation->title ?? '—'));
        $add('operation.status', 'Status', $operation->status->label());
        $add('operation.vessel', 'Vessel', $operation->vessel?->name);
        $add('operation.cargo', 'Cargo', $operation->commodity->name);
        $add('operation.route', 'Route', $operation->loadPort->name.' → '.$operation->dischargePort->name);

        // Quantity and progress
        $add('quantity.reference', 'Reference quantity (what should arrive)',
            $progress->reference !== null ? $this->quantities->format($progress->reference) : null, $progress->referenceConfidence);
        $add('quantity.delivered', 'Delivered so far', $this->quantities->format($progress->discharged), $progress->dischargedConfidence);
        $add('progress.pct', 'Progress', $progress->progressPct !== null ? $progress->progressPct->toScale(1, RoundingMode::HalfUp)->toString().' %' : null);
        $add('progress.remaining', 'Remaining', $progress->remaining !== null ? $this->quantities->format($progress->remaining) : null);
        $add('progress.last_24h', 'Delivered in the last 24 hours', $this->quantities->format($progress->last24Hours));
        $add('progress.per_day', 'Average per day', $progress->averagePerDay !== null ? $this->quantities->format($progress->averagePerDay) : null);
        $add('progress.required_per_day', 'Needed per day to finish on the laycan', $progress->requiredPerDay !== null ? $this->quantities->format($progress->requiredPerDay) : null,
            null, $progress->isBehindRequiredRate() ? 'the last 24 hours are below this rate' : null);
        $add('progress.eta', 'Estimated completion', $progress->estimatedCompletion !== null ? $this->time->format($progress->estimatedCompletion) : null);
        $add('trips.total', 'Trips', (string) $progress->legs, null, $progress->inTransit.' in transit, '.$progress->delivered.' delivered');
        $add('trips.payload', 'Average payload', $progress->averagePayload !== null ? $this->quantities->format($progress->averagePayload) : null);

        // Reconciliation
        $reconciliation = $progress->reconciliation;
        $headline = $reconciliation?->headline();
        $add('reconciliation.variance', 'Quantity variance against the reference',
            $reconciliation !== null ? $this->quantities->format($reconciliation->varianceAbs).' ('.$reconciliation->variancePct->toScale(2, RoundingMode::HalfUp)->toString().' %)' : null,
            $reconciliation?->confidence,
            $reconciliation === null ? null : ($headline !== null ? $headline->key : $reconciliation->strategy->value).', '.$reconciliation->stage->value.' stage'.
                ($reconciliation->withinTolerance === null ? '' : ($reconciliation->withinTolerance ? ', within tolerance' : ', outside tolerance')));
        $add('reconciliation.exposure', 'Value of that variance',
            $reconciliation?->financialExposure !== null ? $reconciliation->financialExposure->format() : null);

        // Laytime
        $laytime = $progress->laytime;
        $add('laytime.state', 'Laytime',
            $laytime === null ? null : ($laytime->isOnDemurrage() ? 'on demurrage' : 'within laytime'),
            $laytime?->confidence,
            $laytime === null ? null : 'allowed '.$this->hours($laytime->allowedMinutes).' h, used '.$this->hours($laytime->usedMinutes).' h, excepted '.$this->hours($laytime->exceptedMinutes).' h');
        $add('laytime.money', 'Demurrage or despatch',
            $laytime === null ? null : ($laytime->demurrage?->format() ?? $laytime->despatch?->format() ?? 'none'),
            null,
            $laytime === null ? null : ($laytime->demurrageMinutes > 0 ? $this->hours($laytime->demurrageMinutes).' h on demurrage' : ($laytime->despatchMinutes > 0 ? $this->hours($laytime->despatchMinutes).' h saved' : null)));

        // What is being chased
        foreach (AnomalySeverity::cases() as $severity) {
            $count = $progress->activeExceptions[$severity->value] ?? 0;
            if ($count > 0) {
                $add('exceptions.'.$severity->value, 'Open exceptions — '.$severity->label(), (string) $count);
            }
        }
        if ($progress->exceptionCount() === 0) {
            $add('exceptions.none', 'Open exceptions', '0');
        }
        $worst = Anomaly::query()->where('operation_id', $operation->id)->active()->orderByRaw("field(severity, 'critical', 'high', 'medium', 'low')")->first();
        $add('exceptions.worst', 'Most serious open exception', $worst !== null ? $worst->description() : null);

        $cases = CaseFile::query()->where('operation_id', $operation->id)->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->get();
        $add('claims.open', 'Open claims', (string) $cases->count());
        $nextBar = $cases->whereNotNull('time_bar_on')->sortBy('time_bar_on')->first();
        $add('claims.next_time_bar', 'Nearest claim time bar',
            $nextBar?->time_bar_on?->toDateString(), null, $nextBar !== null ? $nextBar->reference.' — '.$nextBar->title : null);

        // Result
        $add('result.revenue', 'Revenue net of tax ('.$pnl->currency.')', $pnl->revenue->isZero() ? null : $pnl->revenue->format());
        $add('result.cost', 'Costs ('.$pnl->currency.')', $pnl->cost->isZero() ? null : $pnl->cost->format());
        $add('result.result', 'Result ('.$pnl->currency.')', $pnl->revenue->isZero() && $pnl->cost->isZero() ? null : $pnl->result->format(),
            null, $pnl->marginPct !== null ? $pnl->marginPct->toString().' % of revenue' : null);
        $add('result.fx', 'FX gain/loss at today\'s rates', $pnl->hasFxEffect() ? $pnl->fxEffect->format() : null,
            null, $pnl->unconverted !== [] ? count($pnl->unconverted).' line(s) have no stored rate and are excluded' : null);

        $facts = [];
        foreach ($rows as $index => [$key, $label, $value, $confidence, $note]) {
            $facts[] = new Fact('F'.($index + 1), $key, $label, $value, $confidence, $note);
        }

        return new FactPack($facts);
    }

    private function hours(int $minutes): string
    {
        return (string) round($minutes / 60, 1);
    }
}

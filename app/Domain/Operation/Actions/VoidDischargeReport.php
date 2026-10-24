<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Operation\Exceptions\InvalidDischargeReport;
use App\Models\DischargeReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Takes a mistaken report out of the count. It stays on record with who voided it and why; the generic audit
 * keeps the old and new values.
 */
final readonly class VoidDischargeReport
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(User $actor, DischargeReport $report, string $reason): DischargeReport
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw new InvalidDischargeReport('reason', 'trips.errors.reason_required');
        }

        return $this->db->transaction(function () use ($report, $reason): DischargeReport {
            $locked = DischargeReport::query()->whereKey($report->id)->lockForUpdate()->firstOrFail();
            if ($locked->voided_at !== null) {
                throw new InvalidDischargeReport('report', 'quantities.reports.errors.already_voided');
            }
            $locked->forceFill(['voided_at' => CarbonImmutable::now('UTC'), 'void_reason' => trim($reason)])->save();

            return $locked;
        });
    }
}

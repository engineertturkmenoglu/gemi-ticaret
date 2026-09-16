<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\Exceptions\InvalidCase;
use App\Models\Anomaly;
use App\Models\CaseEvidence;
use App\Models\CaseFile;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\MeasurementEvent;
use App\Models\PhotoEvidence;
use App\Models\ReconciliationRun;
use App\Models\SofEvent;
use App\Models\TransportLeg;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Adds a record of the same operation to a case's evidence pack (idempotent).
 */
final readonly class AttachCaseEvidence
{
    public const array TYPES = ['anomaly', 'transport_leg', 'measurement_event', 'photo_evidence', 'reconciliation_run', 'laytime_calculation', 'sof_event', 'invoice', 'document'];

    public function __invoke(User $actor, CaseFile $case, Model $subject, ?string $note = null): CaseEvidence
    {
        $type = $subject->getMorphClass();
        if (! in_array($type, self::TYPES, true) || $this->operationIdOf($subject) !== $case->operation_id) {
            throw new InvalidCase('evidence', 'cases.errors.evidence_not_in_operation');
        }

        /** @var int $id */
        $id = $subject->getKey();
        $evidence = CaseEvidence::query()->where('case_file_id', $case->id)->where('evidence_type', $type)->where('evidence_id', $id)->first();
        if ($evidence !== null) {
            return $evidence;
        }

        $evidence = new CaseEvidence;
        $evidence->forceFill([
            'case_file_id' => $case->id,
            'evidence_type' => $type,
            'evidence_id' => $id,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 500) : null,
            'added_by_user_id' => $actor->id,
        ])->save();

        return $evidence;
    }

    private function operationIdOf(Model $subject): ?int
    {
        return match (true) {
            $subject instanceof Anomaly, $subject instanceof TransportLeg, $subject instanceof MeasurementEvent, $subject instanceof ReconciliationRun,
            $subject instanceof LaytimeCalculation, $subject instanceof SofEvent, $subject instanceof Invoice => $subject->operation_id,
            $subject instanceof PhotoEvidence => $subject->measurement->operation_id,
            $subject instanceof Document => $subject->documentable_type === 'operation' ? $subject->documentable_id : null,
            default => null,
        };
    }
}

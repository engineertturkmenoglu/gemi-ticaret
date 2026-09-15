<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Anomaly\Actions\TriageAnomaly;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Operation\Services\CompanySequenceGenerator;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Contract;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Opens a case with a gapless CASE-YYYY-NNNN reference and its initial evidence pack. Open anomalies
 * put into the case are acknowledged.
 */
final readonly class OpenCase
{
    public function __construct(
        private ConnectionInterface $db,
        private CompanySequenceGenerator $sequences,
        private SaveCaseDetails $details,
        private AttachCaseEvidence $attach,
        private TriageAnomaly $triage,
    ) {}

    /**
     * @param  list<Model>  $evidence
     */
    public function __invoke(User $actor, Operation $operation, CaseData $data, array $evidence = [], ?LaytimeCalculation $calculation = null, ?Contract $contract = null): CaseFile
    {
        $this->details->assertValid($data);

        if ($calculation !== null && $calculation->operation_id !== $operation->id) {
            throw new InvalidCase('evidence', 'cases.errors.evidence_not_in_operation');
        }

        return $this->db->transaction(function () use ($actor, $operation, $data, $evidence, $calculation, $contract): CaseFile {
            $now = CarbonImmutable::now('UTC');
            $case = new CaseFile;
            $case->forceFill([
                'operation_id' => $operation->id,
                'reference' => sprintf('CASE-%d-%04d', $now->year, $this->sequences->next('case:'.$now->year)),
                'status' => CaseStatus::Open,
                'amount_recovered' => '0',
                'created_by_user_id' => $actor->id,
                'laytime_calculation_id' => $calculation?->id,
                'contract_id' => $contract?->id,
                ...$this->details->attributes($data),
            ])->save();

            foreach ($evidence as $subject) {
                ($this->attach)($actor, $case, $subject);
                if ($subject instanceof Anomaly && $subject->status === AnomalyStatus::Open) {
                    ($this->triage)($actor, $subject, AnomalyStatus::Acknowledged, __('cases.anomaly_in_case', ['reference' => $case->reference]));
                }
            }

            return $case;
        });
    }
}

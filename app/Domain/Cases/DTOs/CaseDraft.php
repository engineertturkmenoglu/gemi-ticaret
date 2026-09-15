<?php

declare(strict_types=1);

namespace App\Domain\Cases\DTOs;

use App\Models\Contract;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use Illuminate\Database\Eloquent\Model;

/**
 * Proposed case contents derived from a detection or a reconciliation run, shown for confirmation.
 */
final readonly class CaseDraft
{
    /**
     * @param  list<Model>  $evidence
     */
    public function __construct(
        public Operation $operation,
        public CaseData $data,
        public array $evidence,
        public ?string $source = null,
        public ?LaytimeCalculation $laytimeCalculation = null,
        public ?Contract $contract = null,
    ) {}
}

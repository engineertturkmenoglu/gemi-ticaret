<?php

declare(strict_types=1);

namespace App\Domain\Cases\Services;

use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Document\Enums\DocumentType;
use App\Models\CaseFile;
use App\Models\Document;

/**
 * Documents a demurrage claim is normally submitted with (SPEC §4). A document counts when it is attached to the
 * case, its operation or its contract; the laytime calculation must be linked to the case.
 */
final class ClaimDocumentChecklist
{
    /**
     * @return list<array{key: string, present: bool}>
     */
    public function for(CaseFile $case): array
    {
        if ($case->type !== CaseType::Demurrage) {
            return [];
        }

        $required = [DocumentType::StatementOfFacts, DocumentType::NoticeOfReadiness];
        $contractType = $case->loadMissing('contract')->contract?->contract_type;
        $required[] = in_array($contractType, [ContractType::VoyageCharter, ContractType::ContractOfAffreightment], true) ? DocumentType::CharterParty : null;
        if ($case->direction === ClaimDirection::Receivable) {
            $required[] = DocumentType::Invoice;
        }

        $present = Document::query()
            ->where(function ($q) use ($case): void {
                $q->where(fn ($w) => $w->where('documentable_type', 'case_file')->where('documentable_id', $case->id))
                    ->orWhere(fn ($w) => $w->where('documentable_type', 'operation')->where('documentable_id', $case->operation_id))
                    ->when($case->contract_id, fn ($w, int $id) => $w->orWhere(fn ($c) => $c->where('documentable_type', 'contract')->where('documentable_id', $id)));
            })
            ->distinct()->pluck('document_type')
            ->map(fn ($type) => $type instanceof DocumentType ? $type->value : (string) $type)
            ->all();

        $items = [['key' => 'laytime_calculation', 'present' => $case->laytime_calculation_id !== null]];
        foreach (array_filter($required) as $type) {
            $items[] = ['key' => $type->value, 'present' => in_array($type->value, $present, true)];
        }

        return $items;
    }

    /**
     * @return list<string>
     */
    public function missing(CaseFile $case): array
    {
        return array_values(array_map(fn (array $i) => $i['key'], array_filter($this->for($case), fn (array $i) => ! $i['present'])));
    }
}

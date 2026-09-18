<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Cases\Services\ClaimDocumentChecklist;
use App\Domain\Intelligence\ValueObjects\Fact;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Models\CaseFile;
use App\Models\CaseNote;

/**
 * One claim flattened into citable facts: who it is against, what happened, what is claimed, what evidence
 * exists and what is still missing. This is what a claim letter may be written from — and nothing else.
 */
final readonly class CaseFactPack
{
    public function __construct(
        private QuantityFormatter $quantities,
        private ClaimDocumentChecklist $checklist,
    ) {}

    public function for(CaseFile $case): FactPack
    {
        $case->loadMissing(['operation.vessel', 'operation.commodity', 'counterparty', 'contract', 'evidence.subject', 'notes', 'documents']);
        $operation = $case->operation;

        /** @var list<array{string, string, string|null, string|null}> $rows */
        $rows = [];
        $add = function (string $key, string $label, ?string $value, ?string $note = null) use (&$rows): void {
            $rows[] = [$key, $label, $value, $note];
        };

        $add('claim.reference', 'Our claim reference', $case->reference);
        $add('claim.type', 'What happened', $case->type->label(), $case->title);
        $add('claim.direction', 'Direction', $case->direction->label());
        $add('claim.counterparty', 'Claim is against', $case->counterparty?->name);
        $add('claim.description', 'What we recorded', $case->description);
        $add('operation.reference', 'Operation', $operation->reference.($operation->title !== null ? ' — '.$operation->title : ''));
        $add('operation.vessel', 'Vessel', $operation->vessel?->name);
        $add('operation.cargo', 'Cargo', $operation->commodity->name);
        $add('contract.reference', 'Contract', $case->contract?->reference);

        $add('amount.detected', 'Amount we calculated', $case->detected()?->format());
        $add('amount.claimed', 'Amount claimed', $case->claimed()?->format());
        $add('amount.agreed', 'Amount agreed so far', $case->agreed()?->format(), $case->agreed_on?->toDateString());
        $add('amount.recovered', 'Amount recovered so far', $case->recovered()->amount->isPositive() ? $case->recovered()->format() : null);
        $quantity = $case->quantity();
        $add('quantity.at_stake', 'Quantity at stake', $quantity !== null ? $this->quantities->format($quantity) : null);

        $add('claim.time_bar', 'Time bar', $case->time_bar_on?->toDateString());
        $add('claim.submitted', 'Claim submitted on', $case->submitted_at?->toDateString());

        $evidence = [];
        foreach ($case->evidence as $item) {
            $evidence[] = __('cases.evidence_types.'.$item->evidence_type).($item->note !== null ? ' ('.$item->note.')' : '');
        }
        $add('evidence.items', 'Evidence attached', $evidence === [] ? null : implode('; ', array_slice($evidence, 0, 20)),
            count($evidence) > 20 ? 'and '.(count($evidence) - 20).' more' : null);
        $add('evidence.documents', 'Documents attached', $case->documents->isEmpty() ? null : $case->documents->pluck('title')->implode('; '));

        $missing = $this->checklist->missing($case);
        $add('evidence.missing', 'Documents the checklist still wants', $missing === [] ? null
            : implode(', ', array_map(fn (string $key) => (string) __('cases.checklist.'.$key), $missing)));

        $correspondence = [];
        foreach ($case->notes->sortBy('occurred_on') as $note) {
            /** @var CaseNote $note */
            if ($note->direction === null) {
                continue;
            }
            $correspondence[] = $note->occurred_on->toDateString().' '.($note->direction === 'out' ? 'we wrote' : 'they wrote')
                .($note->external_reference !== null ? ' ('.$note->external_reference.')' : '');
        }
        $add('correspondence.so_far', 'Correspondence so far', $correspondence === [] ? null : implode('; ', $correspondence));

        $facts = [];
        foreach ($rows as $index => [$key, $label, $value, $note]) {
            $facts[] = new Fact('F'.($index + 1), $key, $label, $value, null, $note);
        }

        return new FactPack($facts);
    }
}

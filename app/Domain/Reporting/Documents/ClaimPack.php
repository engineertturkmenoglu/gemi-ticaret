<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Documents;

use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Cases\Services\ClaimDocumentChecklist;
use App\Models\CaseFile;
use App\Models\Document;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a claim is sent with: a cover that states the claim, its amounts and its deadline, the evidence it rests on,
 * the correspondence so far — and the stored documents themselves, those attached to the claim and those cited as
 * its evidence, each only if the reader may open it.
 */
final readonly class ClaimPack
{
    public function __construct(
        private ClaimDocumentChecklist $checklist,
        private CaseCalendar $calendar,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(CaseFile $case, User $reader): array
    {
        $case->loadMissing([
            'operation.vessel', 'operation.dischargePort', 'counterparty', 'owner', 'contract',
            'evidence' => fn ($q) => $q->orderBy('id'), 'evidence.subject',
            'notes' => fn ($q) => $q->with('user:id,name'),
        ]);

        $today = CarbonImmutable::parse($this->calendar->today()->toDateString(), 'UTC');

        return [
            'case' => $case,
            'checklist' => $this->checklist->for($case),
            'documents' => $this->documents($case, $reader),
            'daysLeft' => $case->time_bar_on !== null && ! $case->status->isClosed() ? (int) $today->diffInDays($case->time_bar_on, false) : null,
        ];
    }

    /**
     * Attached to the claim, then cited as its evidence; each once, and only what this reader may open.
     *
     * @return Collection<int, Document>
     */
    public function documents(CaseFile $case, User $reader): Collection
    {
        $attached = Document::query()->where('documentable_type', $case->getMorphClass())->where('documentable_id', $case->id)->orderBy('id')->get();
        $cited = $case->evidence->where('evidence_type', 'document')->pluck('evidence_id')->all();
        $evidence = $cited === [] ? collect() : Document::query()->whereIn('id', $cited)->orderBy('id')->get();

        return $attached->concat($evidence)->unique('id')
            ->filter(fn (Document $document) => $reader->can('view', $document))
            ->values();
    }
}

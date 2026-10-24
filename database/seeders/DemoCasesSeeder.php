<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Cases\Actions\AddCaseNote;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\SaveCaseDetails;
use App\Domain\Cases\Actions\SendClaimTimeBarAlerts;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Reconciliation\Actions\RunReconciliation;
use App\Models\Anomaly;
use App\Models\Company;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * A carrier claim for MV Aurora's largest trip shortage: submitted, partly recovered, time bar approaching —
 * so the "detected → recovered" story is visible from the first login. The split cargo's worst truck becomes a
 * claim the owner keeps for themself, every operation with evidence gets a saved reconciliation, and the time-bar
 * alerts go out once so each claim owner finds them in their notifications.
 */
class DemoCasesSeeder extends Seeder
{
    public function run(TenantContext $tenant, SyncAnomalies $sync, CaseDraftFactory $drafts, OpenCase $open, SaveCaseDetails $save, TransitionCase $transition, AddCaseNote $note, RecordRecovery $recover, RunReconciliation $reconcile): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();

        $owner = User::query()->where('email', 'owner@atlas-commodities.test')->sole();
        $operations = User::query()->where('email', 'operations@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas, $sync, $drafts, $open, $save, $transition, $note, $recover, $reconcile, $commercial, $owner, $operations): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
            $split = Operation::query()->where('title', 'Split cargo — steam coal off two ships')->sole();
            // The quantity picture as it stands, saved so its history and drill-down are on the reconciliation page.
            foreach ([$aurora, $levant, $split] as $operation) {
                $reconcile($operations, $operation);
            }

            $sync($aurora);

            $anomaly = Anomaly::query()->where('operation_id', $aurora->id)->where('rule', AnomalyRule::LegShortage)
                ->orderBy('quantity_base')->with(['operation', 'subject'])->firstOrFail();
            $draft = $drafts->fromAnomaly($anomaly);
            $today = CarbonImmutable::parse(CarbonImmutable::now($atlas->default_timezone)->toDateString(), 'UTC');

            $case = $open($commercial, $aurora, new CaseData(
                type: $draft->data->type, title: $draft->data->title, currency: $draft->data->currency,
                description: $draft->data->description, counterparty: $draft->data->counterparty, owner: $commercial,
                amountDetected: $draft->data->amountDetected, quantity: $draft->data->quantity, timeBarOn: $today->addDays(9),
            ), $draft->evidence);

            $claimed = $draft->data->amountDetected ?? '171.8250';
            $save($commercial, $case, new CaseData(
                type: $case->type, title: $case->title, currency: $case->currency, description: $case->description, counterparty: $draft->data->counterparty,
                owner: $commercial, amountDetected: $case->amount_detected, amountClaimed: $claimed, quantity: $case->quantity(), timeBarOn: $case->time_bar_on,
            ));
            $transition($commercial, $case, CaseStatus::Submitted);
            $note($commercial, $case, CaseNoteKind::Correspondence, 'Claim letter with weighbridge tickets and photo evidence sent to the carrier.', $today->subDays(3), 'out', 'ATL-CL-2026-014');
            $note($commercial, $case, CaseNoteKind::Correspondence, 'Carrier accepts half now; asks for the destination weighbridge calibration certificate for the rest.', $today->subDays(1), 'in', 'AL/2026/88');
            $transition($commercial, $case, CaseStatus::Negotiating);
            $recover($commercial, $case, (string) BigDecimal::of($claimed)->dividedBy(2, 2, RoundingMode::Down), $today, 'CN-4471', 'Credit note on next freight invoice');
            DemoDocuments::store($commercial, $case, DocumentType::Correspondence, 'atl-cl-2026-014.pdf', 'Claim letter ATL-CL-2026-014 to Anadolu Lojistik', [
                'To: Anadolu Lojistik Taşımacılık A.Ş., dispatch department', 'Re: MV Aurora - shortage on delivery, '.$case->title, '',
                'The truck below delivered materially less than it loaded at the port weighbridge. Under clause 7 of the 2026',
                'framework agreement the carrier is liable for losses in transit above the agreed tolerance of 0.5 % per truck.',
                '', 'Enclosed: port and destination weighbridge tickets, ticket photographs, seal record.',
                'We claim the value of the shortage at the contract price and ask for a credit note within 14 days.', '', 'Atlas Commodities, commercial department',
            ]);
            DemoDocuments::store($commercial, $case, DocumentType::WeighbridgeTicket, 'isc-weighbridge-calibration-2026.pdf', 'Destination weighbridge calibration certificate', [
                'Iskenderun Steel Works - weighbridge no. 2 (60 t, 18 m)', 'Verification by TSE accredited laboratory, certificate no. KAL-2026-0418',
                'Result: within class III tolerance at 10, 20, 40 and 60 t test loads', 'Valid until the end of the calendar year', '', 'Requested by the carrier before paying the balance of the claim.',
            ]);

            // The split cargo's worst truck: the owner keeps this one, against the carrier that drove it.
            $sync($split);
            $worst = Anomaly::query()->where('operation_id', $split->id)->where('rule', AnomalyRule::LegShortage)
                ->orderBy('quantity_base')->with(['operation', 'subject'])->first();
            if ($worst !== null) {
                $splitDraft = $drafts->fromAnomaly($worst);
                $splitCase = $open($owner, $split, new CaseData(
                    type: $splitDraft->data->type, title: $splitDraft->data->title, currency: $splitDraft->data->currency,
                    description: $splitDraft->data->description, counterparty: $splitDraft->data->counterparty, owner: $owner,
                    amountDetected: $splitDraft->data->amountDetected, quantity: $splitDraft->data->quantity, timeBarOn: $today->addDays(12),
                ), $splitDraft->evidence);
                $note($owner, $splitCase, CaseNoteKind::Note, 'Seal intact at the gate, so the loss is on the road. Ask the carrier for the GPS track before we write.', $today);
                DemoDocuments::store($owner, $splitCase, DocumentType::Correspondence, 'gps-track-request-'.$splitCase->reference.'.pdf', 'Request for the GPS track, '.$splitCase->title, [
                    'To: the carrier\'s dispatch desk', 'Re: '.$split->title.' - one truck delivered short', '',
                    'The seal recorded at the port gate was intact on arrival, yet the destination weighbridge shows a loss well',
                    'above the agreed tolerance. Please send the vehicle\'s GPS track and stop log for the trip within three working days.',
                    '', 'Atlas Commodities',
                ]);
            }

            // The daily alert run, once now: each claim owner finds their deadlines in their notifications.
            $queue = config('queue.default');
            config(['queue.default' => 'sync']);
            try {
                app(SendClaimTimeBarAlerts::class)();
            } finally {
                config(['queue.default' => $queue]);
            }
        });
    }
}

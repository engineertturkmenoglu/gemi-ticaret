<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Cases\Actions\AddCaseNote;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\SaveCaseDetails;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Models\Anomaly;
use App\Models\Company;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * A carrier claim for MV Aurora's largest trip shortage: submitted, partly recovered, time bar approaching —
 * so the "detected → recovered" story is visible from the first login.
 */
class DemoCasesSeeder extends Seeder
{
    public function run(TenantContext $tenant, SyncAnomalies $sync, CaseDraftFactory $drafts, OpenCase $open, SaveCaseDetails $save, TransitionCase $transition, AddCaseNote $note, RecordRecovery $recover): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas, $sync, $drafts, $open, $save, $transition, $note, $recover, $commercial): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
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
        });
    }
}

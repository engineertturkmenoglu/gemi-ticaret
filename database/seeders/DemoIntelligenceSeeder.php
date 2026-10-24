<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Document\Enums\DocumentType;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\AiStatus;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Services\ContractTermSchema;
use App\Domain\Intelligence\Services\ExplainOperation;
use App\Domain\Intelligence\Services\ExplainPortfolio;
use App\Domain\Intelligence\Services\ExtractSofEvents;
use App\Domain\Intelligence\Services\OperationFactPack;
use App\Domain\Intelligence\Services\PortfolioFactPack;
use App\Domain\Reporting\Services\PortfolioReport;
use App\Domain\Sof\Enums\PortSide;
use App\Models\AiInteraction;
use App\Models\AiInterpretation;
use App\Models\AiProposal;
use App\Models\AiProposalField;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;

/**
 * What the AI features look like once someone has used them: readings of MV Aurora, the MV Levant Star, the split
 * cargo and the portfolio, a contract-terms proposal and a statement-of-facts proposal waiting for confirmation, and
 * the usage log behind them.
 *
 * These are seeded records of past runs, not live calls — the demo works with no provider configured, which is
 * also how a customer's first day works. Every reading cites the fact ids of the pack it is stored against, so
 * the screens highlight the same facts they would after a real call.
 */
class DemoIntelligenceSeeder extends Seeder
{
    public function run(TenantContext $tenant, OperationFactPack $operationFacts, PortfolioFactPack $portfolioFacts, PortfolioReport $portfolio, ContractTermSchema $schema): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();
        $executive = User::query()->where('email', 'executive@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas, $commercial, $executive, $operationFacts, $portfolioFacts, $portfolio, $schema): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $now = CarbonImmutable::now('UTC');

            // One operation reading, written from the facts the screen shows today.
            $pack = $operationFacts->for($aurora);
            $byKey = [];
            foreach ($pack->facts as $fact) {
                $byKey[$fact->key] = $fact->id;
            }
            $cite = fn (string $key) => '['.($byKey[$key] ?? 'F1').']';

            $operationReading = <<<TEXT
                Discharge is the live problem. The vessel is on demurrage {$cite('laytime.state')} and the clock is
                running at {$cite('laytime.money')}, while the last 24 hours {$cite('progress.last_24h')} are below
                the rate needed to finish on the laycan {$cite('progress.required_per_day')}. Every further day
                costs more than the haulage it is waiting for.

                The quantity picture is not yet settled: the variance against the reference figure stands at
                {$cite('reconciliation.variance')}, valued at {$cite('reconciliation.exposure')}. That is a claim
                worth preparing, not yet a claim worth sending.

                Exceptions are the reason to act today: {$cite('exceptions.open')} open, the most serious being
                {$cite('exceptions.worst')}. Clear those before the demurrage argument is made, because the
                counterparty will read them too.
                TEXT;

            $interaction = $this->interaction($atlas, $commercial, AiPurpose::ExplainOperation, ExplainOperation::PROMPT_VERSION, $aurora, 4120, 384, $now->subHours(3));
            $this->interpretation($atlas, $aurora, null, AiPurpose::ExplainOperation, ExplainOperation::PROMPT_VERSION,
                $pack->fingerprint(), $pack->text(), $this->tidy($operationReading), $pack->citedIn($operationReading), $interaction, $commercial, $now->subHours(3));

            // One executive reading of the portfolio as it stands.
            $portfolioPack = $portfolioFacts->for($portfolio->summary());
            $keys = [];
            foreach ($portfolioPack->facts as $fact) {
                $keys[$fact->key] = $fact->id;
            }
            $citeP = fn (string $key) => '['.($keys[$key] ?? 'F1').']';

            $executiveReading = <<<TEXT
                Two things are time-critical. A claim reaches its time bar within the fortnight
                {$citeP('claims.at_risk')} — the nearest is {$citeP('claims.next_time_bar')} — and demurrage is
                running against us at {$citeP('laytime.exposure')} on {$citeP('laytime.on_demurrage')}.

                One received invoice bills more than our own records support {$citeP('invoices.overbilled')}, out of
                {$citeP('invoices.to_approve')} waiting for a decision. Approving it would cost more than the hour
                it takes to challenge it.

                Everything else can wait: {$citeP('exceptions.open')} exceptions are open, and the finished
                operations show {$citeP('result.completed')}.
                TEXT;

            $executiveInteraction = $this->interaction($atlas, $executive, AiPurpose::ExecutiveReading, ExplainPortfolio::PROMPT_VERSION, null, 2870, 301, $now->subHours(2));
            $this->interpretation($atlas, null, null, AiPurpose::ExecutiveReading, ExplainPortfolio::PROMPT_VERSION,
                $portfolioPack->fingerprint(), $portfolioPack->text(), $this->tidy($executiveReading), $portfolioPack->citedIn($executiveReading), $executiveInteraction, $executive, $now->subHours(2));

            // A contract-terms proposal waiting for someone to confirm it, field by field.
            $charter = Contract::query()->where('reference', 'CP-AURORA-2026-07')->first();
            $document = $charter?->documents()->latest('id')->first();
            if ($charter !== null) {
                $proposalInteraction = $this->interaction($atlas, $commercial, AiPurpose::ExtractContract, 'contract-terms@1', $charter, 9840, 412, $now->subHours(5));
                $proposal = new AiProposal;
                $proposal->forceFill([
                    'company_id' => $atlas->id,
                    'purpose' => AiPurpose::ExtractContract,
                    'status' => ProposalStatus::Pending,
                    'subject_type' => $charter->getMorphClass(),
                    'subject_id' => $charter->id,
                    'document_id' => $document?->id,
                    'source_name' => $document !== null ? $document->title : 'Charter party MV Aurora',
                    'prompt_version' => 'contract-terms@1',
                    'ai_interaction_id' => $proposalInteraction->id,
                    'created_by_user_id' => $commercial->id,
                    'created_at' => $now->subHours(5),
                    'updated_at' => $now->subHours(5),
                ])->save();

                foreach ([
                    ['laytime_allowed_hours', '96', 'Laytime: 96 running hours SHINC, both ends.'],
                    ['demurrage_rate_per_day', '32000', 'Demurrage USD 32,000 per day pro rata.'],
                    ['demurrage_currency', 'USD', 'Demurrage USD 32,000 per day pro rata.'],
                    ['claim_time_bar_days', '90', 'Claims to be presented with supporting documents within 90 days of completion of discharge.'],
                    ['notice_time_hours', '6', 'Notice time six (6) hours after valid NOR tendered.'],
                ] as [$path, $value, $quote]) {
                    $field = new AiProposalField;
                    $field->forceFill([
                        'company_id' => $atlas->id,
                        'ai_proposal_id' => $proposal->id,
                        'path' => $path,
                        'status' => ProposalFieldStatus::Pending,
                        'proposed_value' => $schema->normalise($path, $value),
                        'quote' => $quote,
                        'current_value' => $schema->current($charter, $path),
                        'created_at' => $now->subHours(5),
                        'updated_at' => $now->subHours(5),
                    ])->save();
                }
            }

            // Readings of the ship that has just started and of the finished split cargo.
            foreach ([
                ['MV Levant Star — steam coal', fn (callable $c): string => <<<TEXT
                    She has only just started, and already the yard is the constraint: the last 24 hours moved
                    {$c('progress.last_24h')} against {$c('progress.required_per_day')} needed to stay inside laytime
                    {$c('laytime.state')}. The stockyard stoppage is laytime that counts against us.

                    Quantities look normal for this stage {$c('reconciliation.variance')}. Watch the exceptions
                    {$c('exceptions.worst')} before the second carrier's trucks double the daily count.
                    TEXT],
                ['Split cargo — steam coal off two ships', fn (callable $c): string => <<<TEXT
                    The operation is finished and the result is in {$c('result.result')}, on revenue of
                    {$c('result.revenue')} against {$c('result.cost')}.

                    The quantity story is the Toros: the variance {$c('reconciliation.variance')} is worth
                    {$c('reconciliation.exposure')}, and it sits on her parcel, not on the Kilikya. One truck explains a
                    good part of it {$c('exceptions.worst')}; the claim against its carrier is open {$c('claims.open')}.
                    TEXT],
            ] as [$title, $write]) {
                $operation = Operation::query()->where('title', $title)->first();
                if ($operation === null) {
                    continue;
                }
                $facts = $operationFacts->for($operation);
                $ids = [];
                foreach ($facts->facts as $fact) {
                    $ids[$fact->key] = $fact->id;
                }
                $reading = $write(fn (string $key) => '['.($ids[$key] ?? 'F1').']');
                $readingCall = $this->interaction($atlas, $commercial, AiPurpose::ExplainOperation, ExplainOperation::PROMPT_VERSION, $operation, 3980, 296, $now->subHours(1));
                $this->interpretation($atlas, $operation, null, AiPurpose::ExplainOperation, ExplainOperation::PROMPT_VERSION,
                    $facts->fingerprint(), $facts->text(), $this->tidy($reading), $facts->citedIn($reading), $readingCall, $commercial, $now->subHours(1));
            }

            $this->sofProposal($atlas, $now);

            // A couple of calls that went wrong, so the usage log is not suspiciously perfect.
            $this->interaction($atlas, $executive, AiPurpose::ExecutiveReading, ExplainPortfolio::PROMPT_VERSION, null, 0, 0, $now->subDay(),
                AiStatus::Failed, 'ai.errors.transport', 'HTTP 529 overloaded_error');
            $this->interaction($atlas, $commercial, AiPurpose::ConnectionTest, 'connection-test@1', null, 14, 3, $now->subDays(2));
        });
    }

    /**
     * The agent's running statement of facts for the MV Levant Star, read by the model: four lines nobody has typed in
     * yet and one that is already on the timeline, each quoting the line it came from, waiting for the port operator.
     */
    private function sofProposal(Company $atlas, CarbonImmutable $now): void
    {
        $port = User::query()->where('email', 'port@atlas-commodities.test')->sole();
        $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->first();
        if ($levant === null || $levant->eta_discharge === null) {
            return;
        }
        $local = fn (CarbonImmutable $at): string => $at->setTimezone('Europe/Istanbul')->format('Y-m-d H:i');
        $eta = $levant->eta_discharge;
        $lines = [
            ['anchored', $eta->addMinutes(10), 'Vessel anchored Iskenderun outer anchorage, position 36°40\'N 036°02\'E.'],
            ['free_pratique_granted', $eta->addHours(3), 'Free pratique granted by the port health authority.'],
            ['pilot_on_board', $eta->addHours(11), 'Pilot on board for berthing at No. 4 coal berth.'],
            ['hatches_opened', $eta->addHours(15)->addMinutes(30), 'Hatch covers nos. 1-5 opened, holds inspected and passed by receivers.'],
            ['commenced_cargo', $eta->addHours(16), 'Commenced discharging with ship\'s cranes and grabs.'],
        ];
        $document = DemoDocuments::store($port, $levant, DocumentType::StatementOfFacts, 'running-sof-levant-star-day-1.pdf', 'Running SOF MV Levant Star, Iskenderun, day 1 (agent)', [
            'Hatay Port Agency - running statement of facts, not yet signed by the master', 'Vessel: MV Levant Star      Port: Iskenderun (local time)', '',
            ...array_map(fn (array $l): string => $local($l[1]).'   '.$l[2], $lines),
        ]);

        $interaction = $this->interaction($atlas, $port, AiPurpose::ExtractSof, ExtractSofEvents::PROMPT_VERSION, $levant, 2640, 358, $now->subMinutes(50));
        $proposal = new AiProposal;
        $proposal->forceFill([
            'company_id' => $atlas->id,
            'purpose' => AiPurpose::ExtractSof,
            'status' => ProposalStatus::Pending,
            'subject_type' => $levant->getMorphClass(),
            'subject_id' => $levant->id,
            'document_id' => $document->id,
            'source_name' => $document->title,
            'prompt_version' => ExtractSofEvents::PROMPT_VERSION,
            'ai_interaction_id' => $interaction->id,
            'created_by_user_id' => $port->id,
            'created_at' => $now->subMinutes(50),
            'updated_at' => $now->subMinutes(50),
        ])->save();

        foreach ($lines as $index => [$code, $at, $quote]) {
            $field = new AiProposalField;
            $field->forceFill([
                'company_id' => $atlas->id,
                'ai_proposal_id' => $proposal->id,
                'path' => 'event.'.($index + 1),
                'status' => ProposalFieldStatus::Pending,
                'proposed_value' => implode('|', [$code, PortSide::Discharge->value, $local($at), '']),
                'quote' => $quote,
                'current_value' => null,
                'created_at' => $now->subMinutes(50),
                'updated_at' => $now->subMinutes(50),
            ])->save();
        }
    }

    private function interaction(
        Company $company,
        User $actor,
        AiPurpose $purpose,
        string $version,
        ?object $subject,
        int $inputTokens,
        int $outputTokens,
        CarbonImmutable $at,
        AiStatus $status = AiStatus::Succeeded,
        ?string $errorKey = null,
        ?string $errorDetail = null,
    ): AiInteraction {
        $cost = ($inputTokens * 3 + $outputTokens * 15) / 1_000_000;

        $interaction = new AiInteraction;
        $interaction->forceFill([
            'company_id' => $company->id,
            'user_id' => $actor->id,
            'purpose' => $purpose,
            'status' => $status,
            'provider' => 'claude',
            'model' => 'claude-sonnet-5',
            'prompt_version' => $version,
            'locale' => 'en',
            'subject_type' => $subject instanceof Model ? $subject->getMorphClass() : null,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost_usd' => number_format($cost, 6, '.', ''),
            'latency_ms' => random_int(1800, 6400),
            'error_key' => $errorKey,
            'error_detail' => $errorDetail,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        return $interaction;
    }

    /**
     * @param  list<string>  $cited
     */
    private function interpretation(
        Company $company,
        ?Operation $operation,
        ?int $caseId,
        AiPurpose $purpose,
        string $version,
        string $fingerprint,
        string $facts,
        string $body,
        array $cited,
        AiInteraction $interaction,
        User $author,
        CarbonImmutable $at,
    ): void {
        $interpretation = new AiInterpretation;
        $interpretation->forceFill([
            'company_id' => $company->id,
            'operation_id' => $operation?->id,
            'case_file_id' => $caseId,
            'purpose' => $purpose,
            'fact_fingerprint' => $fingerprint,
            'locale' => 'en',
            'prompt_version' => $version,
            'facts' => $facts,
            'body' => $body,
            'cited' => implode(',', $cited),
            'ai_interaction_id' => $interaction->id,
            'created_by_user_id' => $author->id,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();
    }

    /**
     * Heredocs keep their indentation and their line breaks; the screens show the text as written, so
     * paragraphs are joined back into paragraphs.
     */
    private function tidy(string $text): string
    {
        $paragraphs = preg_split('/\n\s*\n/', trim($text)) ?: [];
        $tidied = array_map(
            fn (string $paragraph) => trim((string) preg_replace('/\s*\n\s*/', ' ', trim($paragraph))),
            $paragraphs,
        );

        return implode("\n\n", $tidied);
    }
}

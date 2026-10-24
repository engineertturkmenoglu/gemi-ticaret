<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Document\Enums\DocumentType;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\Actions\ReviseSofEvent;
use App\Domain\Sof\Actions\SaveCustomSofEventType;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofCategory;
use App\Models\Company;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * Statement of facts for MV Aurora: loading at Taranto and the ongoing discharge at Iskenderun, including a weather
 * stoppage and time lost waiting for trucks — one line corrected once the agent's signed copy arrived. The MV Levant
 * Star's timeline runs from Taranto to her first hours alongside, with two event types the company defined itself.
 */
class DemoSofSeeder extends Seeder
{
    public function run(RecordSofEvent $record, ReviseSofEvent $revise, SaveCustomSofEventType $customType, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $portOperator = User::query()->where('email', 'port@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($record, $revise, $customType, $portOperator): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            // Anchor the story to the seeded ETA so the demo stays consistent whenever it is seeded.
            $eta = $aurora->eta_discharge ?? CarbonImmutable::now('UTC')->subDays(4);
            $loadStart = $eta->subDays(9);

            $events = [
                // Taranto (load port)
                ['arrived_roads', PortSide::Load, $loadStart, null, DataConfidence::Confirmed],
                ['nor_tendered', PortSide::Load, $loadStart->addMinutes(30), null, DataConfidence::Confirmed],
                ['all_fast', PortSide::Load, $loadStart->addHours(14), null, DataConfidence::Confirmed],
                ['commenced_cargo', PortSide::Load, $loadStart->addHours(16), null, DataConfidence::Confirmed],
                ['completed_cargo', PortSide::Load, $loadStart->addHours(52), null, DataConfidence::Confirmed],
                ['final_draft_survey', PortSide::Load, $loadStart->addHours(52)->addMinutes(30), $loadStart->addHours(55), DataConfidence::Surveyor],
                ['documents_on_board', PortSide::Load, $loadStart->addHours(58), null, DataConfidence::Confirmed],
                ['sailed', PortSide::Load, $loadStart->addHours(60), null, DataConfidence::Confirmed],
                // Iskenderun (discharge port)
                ['arrived_roads', PortSide::Discharge, $eta, null, DataConfidence::Confirmed],
                ['nor_tendered', PortSide::Discharge, $eta->addMinutes(20), null, DataConfidence::Confirmed],
                ['awaiting_berth', PortSide::Discharge, $eta->addMinutes(30), $eta->addHours(19), DataConfidence::Confirmed],
                ['nor_accepted', PortSide::Discharge, $eta->addHours(6), null, DataConfidence::Confirmed],
                ['all_fast', PortSide::Discharge, $eta->addHours(20), null, DataConfidence::Confirmed],
                ['initial_draft_survey', PortSide::Discharge, $eta->addHours(20)->addMinutes(30), $eta->addHours(23), DataConfidence::Surveyor],
                ['commenced_cargo', PortSide::Discharge, $eta->addHours(24), null, DataConfidence::Confirmed],
                ['weather_stoppage', PortSide::Discharge, $eta->addHours(40), $eta->addHours(46)->addMinutes(30), DataConfidence::Confirmed],
                ['awaiting_trucks', PortSide::Discharge, $eta->addHours(60), $eta->addHours(63), DataConfidence::Imported],
            ];

            foreach ($events as [$code, $side, $start, $end, $confidence]) {
                $record($portOperator, $aurora, new SofEventData($type($code), $side, $start, $end, $confidence));
            }

            // Event types of the company's own: what Iskenderun's customs and the steel works' yard do to a discharge.
            $customs = $customType('Customs inspection completed', SofCategory::Documentation, false);
            $yardFull = $customType('Receiver stockyard full', SofCategory::Stoppage, true, laytimeEffect: LaytimeEffect::Counts);
            $record($portOperator, $aurora, new SofEventData($customs, PortSide::Discharge, $eta->addHours(9), null, DataConfidence::Confirmed, remarks: 'Hold inspection by Iskenderun customs, no findings.'));

            // The agent's signed statement of facts arrived: the truck wait was longer than the gate log said.
            $signed = DemoDocuments::store($portOperator, $aurora, DocumentType::StatementOfFacts, 'sof-aurora-iskenderun-signed.pdf', 'Statement of facts MV Aurora, Iskenderun (signed)',
                $this->statement('MV Aurora', 'Iskenderun', $events, $eta));
            $wait = SofEvent::query()->where('operation_id', $aurora->id)->whereHas('type', fn ($q) => $q->where('code', 'awaiting_trucks'))->sole();
            $revise($portOperator, $wait, new SofEventData($type('awaiting_trucks'), PortSide::Discharge, $wait->occurred_at, $eta->addHours(63)->addMinutes(20), DataConfidence::Confirmed, $signed,
                'Trucks resumed at the gate 20 minutes later than the gate log shows.'), 'Agent\'s signed SOF received: trucks resumed at 20 past, not on the hour. Confirmed against the gate camera.');
            $nor = DemoDocuments::store($portOperator, $aurora, DocumentType::NoticeOfReadiness, 'nor-aurora-iskenderun.pdf', 'Notice of readiness MV Aurora, Iskenderun', [
                'To: Atlas Commodities, as charterers, and Iskenderun Steel Works, as receivers',
                'Vessel: MV Aurora (IMO 9074729), arrived Iskenderun outer anchorage '.$eta->setTimezone('Europe/Istanbul')->format('d.m.Y H:i').' local time.',
                'The vessel is in all respects ready to discharge her cargo of 18,500 t steam coal in accordance with the charter party.',
                'Tendered: '.$eta->addMinutes(20)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i').' local time.',
                'Accepted: '.$eta->addHours(6)->setTimezone('Europe/Istanbul')->format('d.m.Y H:i').' local time, subject to the terms of the charter party.',
                '', 'Master, MV Aurora                                    For receivers: Hatay Port Agency, as agents only',
            ]);

            $this->levantStar($record, $portOperator, $type, $yardFull);
        });
    }

    /**
     * @param  callable(string): SofEventType  $type
     */
    private function levantStar(RecordSofEvent $record, User $portOperator, callable $type, SofEventType $yardFull): void
    {
        $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
        $eta = $levant->eta_discharge ?? CarbonImmutable::now('UTC')->subHours(30);
        $loadStart = $eta->subDays(8);

        $events = [
            ['arrived_roads', PortSide::Load, $loadStart, null, DataConfidence::Confirmed],
            ['nor_tendered', PortSide::Load, $loadStart->addMinutes(45), null, DataConfidence::Confirmed],
            ['all_fast', PortSide::Load, $loadStart->addHours(9), null, DataConfidence::Confirmed],
            ['commenced_cargo', PortSide::Load, $loadStart->addHours(11), null, DataConfidence::Confirmed],
            ['completed_cargo', PortSide::Load, $loadStart->addHours(70), null, DataConfidence::Confirmed],
            ['final_draft_survey', PortSide::Load, $loadStart->addHours(70)->addMinutes(30), $loadStart->addHours(73), DataConfidence::Surveyor],
            ['sailed', PortSide::Load, $loadStart->addHours(78), null, DataConfidence::Confirmed],
            ['arrived_roads', PortSide::Discharge, $eta, null, DataConfidence::Confirmed],
            ['nor_tendered', PortSide::Discharge, $eta->addMinutes(15), null, DataConfidence::Confirmed],
            ['nor_accepted', PortSide::Discharge, $eta->addHours(6)->addMinutes(15), null, DataConfidence::Confirmed],
            ['all_fast', PortSide::Discharge, $eta->addHours(12), null, DataConfidence::Confirmed],
            ['initial_draft_survey', PortSide::Discharge, $eta->addHours(12)->addMinutes(30), $eta->addHours(15), DataConfidence::Surveyor],
            ['commenced_cargo', PortSide::Discharge, $eta->addHours(16), null, DataConfidence::Confirmed],
        ];
        foreach ($events as [$code, $side, $start, $end, $confidence]) {
            $record($portOperator, $levant, new SofEventData($type($code), $side, $start, $end, $confidence));
        }
        $record($portOperator, $levant, new SofEventData($yardFull, PortSide::Discharge, $eta->addHours(22), $eta->addHours(24), DataConfidence::Imported,
            remarks: 'Steel works stockyard B full; trucks held at the gate until the stacker reclaimed.'));

        DemoDocuments::store($portOperator, $levant, DocumentType::StatementOfFacts, 'sof-levant-star-taranto.pdf', 'Statement of facts MV Levant Star, Taranto (signed)',
            $this->statement('MV Levant Star', 'Taranto', $events, $loadStart));
    }

    /**
     * The statement of facts as the agent types it: one line per event in the port's local time.
     *
     * @param  list<array{0: string, 1: PortSide, 2: CarbonImmutable, 3: CarbonImmutable|null, 4: DataConfidence}>  $events
     * @return list<string>
     */
    private function statement(string $vessel, string $port, array $events, CarbonImmutable $from): array
    {
        $zone = $port === 'Taranto' ? 'Europe/Rome' : 'Europe/Istanbul';
        $lines = ['Vessel: '.$vessel, 'Port: '.$port.' (all times local, '.$zone.')', 'Voyage beginning '.$from->setTimezone($zone)->format('d.m.Y'), ''];
        foreach ($events as [$code, $side, $start, $end]) {
            if ($side !== ($port === 'Taranto' ? PortSide::Load : PortSide::Discharge)) {
                continue;
            }
            $lines[] = sprintf('%s   %s%s', $start->setTimezone($zone)->format('d.m.Y H:i'), ucfirst(str_replace('_', ' ', $code)), $end !== null ? ' until '.$end->setTimezone($zone)->format('d.m.Y H:i') : '');
        }

        return [...$lines, '', 'Remarks: none other than stated above.', '', 'Master                                Agent                                Receivers / shippers'];
    }
}

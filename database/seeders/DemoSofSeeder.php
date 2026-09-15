<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Company;
use App\Models\Operation;
use App\Models\SofEventType;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Statement of facts for MV Aurora: loading at Taranto and the ongoing discharge at Iskenderun,
 * including a weather stoppage and time lost waiting for trucks.
 */
class DemoSofSeeder extends Seeder
{
    public function run(RecordSofEvent $record, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $portOperator = User::query()->where('email', 'port@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($record, $portOperator): void {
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
        });
    }
}

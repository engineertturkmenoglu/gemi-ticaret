<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Laytime and demurrage story: MV Aurora's charter laytime (running on demurrage) and MV Ege Trader, a coal cargo
 * completed about 80 days ago whose demurrage receivable from the buyer is still being prepared — its 90-day time bar
 * is ten days away and documents are missing.
 */
class DemoLaytimeSeeder extends Seeder
{
    public function run(TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operations = User::query()->where('email', 'operations@atlas-commodities.test')->sole();
        $port = User::query()->where('email', 'port@atlas-commodities.test')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($operations, $port, $commercial): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            app(SaveLaytimeCalculation::class)($commercial, $aurora, PortSide::Discharge);

            $coal = Commodity::query()->where('name', 'Steam coal')->sole();
            $taranto = Port::query()->where('unlocode', 'ITTAR')->sole();
            $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();
            $buyer = Counterparty::query()->where('name', 'Iskenderun Steel Works')->sole();
            $today = CarbonImmutable::now($iskenderun->timezone)->startOfDay();
            // Completion 80 local days ago, at 18:00 in Iskenderun.
            $completed = $today->subDays(80)->setTime(18, 0)->utc();
            $nor = $completed->subHours(76);

            $ege = app(SaveOperation::class)($operations, new OperationData(
                commodity: $coal, loadPort: $taranto, dischargePort: $iskenderun, vessel: Vessel::query()->where('name', 'MV Ege Trader')->sole(),
                supplier: Counterparty::query()->where('name', 'Mediterranean Coal Trading')->sole(),
                buyer: $buyer, agent: Counterparty::query()->where('name', 'Hatay Port Agency')->sole(),
                blQuantityValue: '12000', blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $nor->subDays(8)->startOfDay(),
                laycanStart: $nor->subDays(11)->startOfDay(), laycanEnd: $nor->subDays(6)->startOfDay(),
                etaDischarge: $nor->subHours(2), title: 'MV Ege Trader — steam coal Q2',
            ));

            $contract = app(SaveContract::class)(new ContractData(
                type: ContractType::Sales, reference: 'ATL-ISC-2026-064', status: ContractStatus::Fulfilled, counterparty: $buyer, commodity: $coal,
                contractDate: $nor->subDays(40)->startOfDay(), incoterm: Incoterm::CFR, loadPort: $taranto, dischargePort: $iskenderun,
                laycanStart: $nor->subDays(11)->startOfDay(), laycanEnd: $nor->subDays(6)->startOfDay(),
                notes: 'CFR Iskenderun. Laytime 48 hours SHINC, demurrage 21,000 USD per day pro rata, claims within 90 days of completion.',
                quantity: '12000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: '128.0000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                dischargeRate: '6000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 12,
                demurrageRatePerDay: '14000', despatchRatePerDay: '7000', demurrageCurrency: 'USD', claimTimeBarDays: 90,
            ));
            app(LinkContractToOperation::class)->link($commercial, $contract, $ege);

            $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            foreach ([
                ['arrived_roads', $nor->subMinutes(30), null], ['nor_tendered', $nor, null], ['all_fast', $nor->addHours(9), null],
                ['commenced_cargo', $nor->addHours(11), null], ['weather_stoppage', $nor->addHours(30), $nor->addHours(38)],
                ['equipment_breakdown', $nor->addHours(50), $nor->addHours(53)], ['completed_cargo', $completed, null],
            ] as [$code, $at, $end]) {
                app(RecordSofEvent::class)($port, $ege, new SofEventData($type($code), PortSide::Discharge, $at, $end, DataConfidence::Confirmed));
            }

            foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging, OperationStatus::Completed] as $status) {
                app(TransitionOperation::class)($operations, $ege, $status);
            }

            ['calculation' => $calculation] = app(SaveLaytimeCalculation::class)($commercial, $ege, PortSide::Discharge);
            $draft = app(CaseDraftFactory::class)->fromLaytime($calculation->load(['operation', 'contract.counterparty']));
            $case = app(OpenCase::class)($commercial, $ege, new CaseData(
                type: $draft->data->type, title: $draft->data->title, currency: $draft->data->currency, description: $draft->data->description,
                counterparty: $draft->data->counterparty, owner: $commercial, amountDetected: $draft->data->amountDetected,
                amountClaimed: $draft->data->amountClaimed, timeBarOn: $draft->data->timeBarOn, direction: $draft->data->direction,
            ), $draft->evidence, $calculation, $contract);
            app(TransitionCase::class)($commercial, $case, CaseStatus::EvidenceGathering);
        });
    }
}

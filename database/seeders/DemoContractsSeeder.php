<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * The contracts behind the operations under way: sales, purchase and voyage charter for the MV Aurora and the
 * MV Levant Star, the haulage framework with the main carrier, and the wheat cargo's sale and purchase, agreed
 * before any ship was fixed. Each one is stored with its signed copy.
 */
class DemoContractsSeeder extends Seeder
{
    public function run(SaveContract $save, LinkContractToOperation $links, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($save, $links, $commercial): void {
            $coal = Commodity::query()->where('name', 'Steam coal')->sole();
            $taranto = Port::query()->where('unlocode', 'ITTAR')->sole();
            $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();
            $party = fn (string $name): Counterparty => Counterparty::query()->where('name', $name)->sole();
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $now = CarbonImmutable::now('UTC');

            $contracts = [
                new ContractData(
                    type: ContractType::Purchase, reference: 'MCT-ATL-2026-031', status: ContractStatus::Active, counterparty: $party('Mediterranean Coal Trading'),
                    laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                    notes: 'API2 average of the month of bill of lading, less 2.50 USD/t. Payment 30 days from NOR.',
                    commodity: $coal, contractDate: $now->subDays(75)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $taranto,
                    quantity: '18500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Formula, priceFormula: 'API2 CIF ARA monthly average of BL month + USD 2.50/t',
                    // FOB stowed and trimmed: the supplier's shiploader and trimming at Taranto.
                    incotermVariant: IncotermVariant::StowedTrimmed,
                ),
                new ContractData(
                    type: ContractType::Sales, reference: 'ATL-ISC-2026-112', status: ContractStatus::Active, counterparty: $party('Iskenderun Steel Works'),
                    laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                    notes: 'CFR Iskenderun, outturn weight at the discharge port governs. Inland delivery to the steel works stockyard agreed with the buyer: we truck from the port at our cost. Payment against documents.',
                    commodity: $coal, contractDate: $now->subDays(70)->startOfDay(), incoterm: Incoterm::CFR, loadPort: $taranto, dischargePort: $iskenderun,
                    quantity: '18500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                    inlandLogistics: InlandLogistics::Ours,
                ),
                new ContractData(
                    type: ContractType::VoyageCharter, reference: 'CP-AURORA-2026-07', status: ContractStatus::Active, counterparty: $party('Aurora Maritime'),
                    notes: 'Gencon 94 terms. Freight 18.50 USD/t on bill of lading quantity, demurrage per day pro rata. No Incoterm or cargo price: a charter buys carriage, not goods.',
                    commodity: $coal, contractDate: $now->subDays(60)->startOfDay(), loadPort: $taranto, dischargePort: $iskenderun,
                    laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                    quantity: '18500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    dischargeRate: '8000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                    demurrageRatePerDay: '18000', despatchRatePerDay: '9000', demurrageCurrency: 'USD', claimTimeBarDays: 90,
                    cargoHandling: CargoHandling::FreeInOutStowed,
                ),
            ];

            foreach ($contracts as $data) {
                $contract = $save($data);
                $links->link($commercial, $contract, $aurora);
                DemoDocuments::forContract($commercial, $contract);
            }

            $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
            $levantContracts = [
                new ContractData(
                    type: ContractType::Purchase, reference: 'MCT-ATL-2026-038', status: ContractStatus::Active, counterparty: $party('Mediterranean Coal Trading'),
                    laycanStart: $now->subDays(11)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                    notes: 'Second lifting under the 2026 term contract. Payment 30 days from NOR.',
                    commodity: $coal, contractDate: $now->subDays(48)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $taranto,
                    quantity: '30000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Formula, priceFormula: 'API2 CIF ARA monthly average of BL month + USD 2.25/t',
                ),
                new ContractData(
                    type: ContractType::Sales, reference: 'ATL-ISC-2026-121', status: ContractStatus::Active, counterparty: $party('Iskenderun Steel Works'),
                    laycanStart: $now->subDays(11)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                    notes: 'CFR Iskenderun, outturn weight at the discharge port governs. Inland delivery to the stockyard agreed with the buyer, trucked by us. 90 % against documents, balance on outturn.',
                    commodity: $coal, contractDate: $now->subDays(45)->startOfDay(), incoterm: Incoterm::CFR, loadPort: $taranto, dischargePort: $iskenderun,
                    quantity: '30000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Fixed, unitPrice: '131.0000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                    inlandLogistics: InlandLogistics::Ours,
                ),
                new ContractData(
                    type: ContractType::VoyageCharter, reference: 'CP-LEVANT-2026-09', status: ContractStatus::Active, counterparty: $party('Marmara Bulk Carriers'),
                    notes: 'Gencon 94, FIOS. Freight 17.25 USD/t on bill of lading quantity. Trimming at the load port and discharge for charterers\' account. Discharge 7,000 t per day SHINC, time shifting from anchorage to berth not to count.',
                    commodity: $coal, contractDate: $now->subDays(40)->startOfDay(), loadPort: $taranto, dischargePort: $iskenderun,
                    laycanStart: $now->subDays(11)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                    quantity: '30000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    dischargeRate: '7000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                    demurrageRatePerDay: '15500', despatchRatePerDay: '7750', demurrageCurrency: 'USD', claimTimeBarDays: 90,
                    cargoHandling: CargoHandling::FreeInOutStowed,
                ),
            ];
            foreach ($levantContracts as $data) {
                $contract = $save($data);
                $links->link($commercial, $contract, $levant);
                DemoDocuments::forContract($commercial, $contract);
            }

            // The haulage framework both coal ships are trucked under.
            $haulage = $save(new ContractData(
                type: ContractType::Logistics, reference: 'AL-FW-2026', status: ContractStatus::Active, counterparty: $party('Anadolu Lojistik'),
                notes: 'Framework haulage agreement 2026, Iskenderun port to the steel works stockyard: 12.50 USD per tonne loaded, minimum 380 USD per truck, waiting time after 4 hours at 150 USD per hour.',
                commodity: $coal, contractDate: $now->subMonths(4)->startOfMonth(), dischargePort: $iskenderun,
            ));
            $links->link($commercial, $haulage, $aurora);
            $links->link($commercial, $haulage, $levant);
            DemoDocuments::forContract($commercial, $haulage);

            // The wheat cargo is bought and sold; the ship is not fixed yet, so there is no charter party.
            $wheat = Commodity::query()->where('name', 'Wheat')->sole();
            $wheatOperation = Operation::query()->where('title', 'Wheat spot cargo')->sole();
            $novorossiysk = Port::query()->where('unlocode', 'RUNVS')->sole();
            $mersin = Port::query()->where('unlocode', 'TRMER')->sole();
            foreach ([
                new ContractData(
                    type: ContractType::Purchase, reference: 'PAT-ATL-2026-019', status: ContractStatus::Active, counterparty: $party('Pontus Agri Trading'),
                    laycanStart: $now->addDays(9)->startOfDay(), laycanEnd: $now->addDays(16)->startOfDay(),
                    notes: 'Milling wheat 12.5 % protein min, GAFTA 49 terms, quality and weight final at load port.',
                    commodity: $wheat, contractDate: $now->subDays(6)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $novorossiysk,
                    quantity: '8500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    priceBasis: PriceBasis::Fixed, unitPrice: '236.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                ),
                new ContractData(
                    type: ContractType::Sales, reference: 'ATL-CUK-2026-007', status: ContractStatus::Draft, counterparty: $party('Çukurova Flour Mills'),
                    laycanStart: $now->addDays(9)->startOfDay(), laycanEnd: $now->addDays(16)->startOfDay(),
                    notes: 'Draft sent to the buyer, awaiting signature. CIF free out Mersin: we insure the cargo to Mersin, the mill discharges and collects. Discharge 3,000 t per day, demurrage as per charter party.',
                    commodity: $wheat, contractDate: $now->subDays(4)->startOfDay(), incoterm: Incoterm::CIF, loadPort: $novorossiysk, dischargePort: $mersin,
                    quantity: '8500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    priceBasis: PriceBasis::Fixed, unitPrice: '260.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                    incotermVariant: IncotermVariant::FreeOut,
                ),
            ] as $data) {
                $contract = $save($data);
                $links->link($commercial, $contract, $wheatOperation);
                DemoDocuments::forContract($commercial, $contract);
            }
            DemoDocuments::store($commercial, $wheatOperation, DocumentType::Correspondence, 'freight-indication-novorossiysk-mersin.pdf', 'Freight indication Novorossiysk → Mersin (Ege Freight Brokers)', [
                'From: Ege Freight Brokers, chartering desk', 'Re: 8,500 t milling wheat, Novorossiysk / Mersin, laycan as per your sale', '',
                'Indicative only, subject to tonnage and owners\' approval:',
                '  Handysize, 1 safe berth each end, 4,000 t SHINC load / 3,000 t SHINC discharge: USD 23.50 - 24.50 per tonne',
                '  Demurrage about USD 9,000 per day, despatch half',
                'Two ships open in the area for the laycan; we will firm up once the sale is signed.',
            ]);
        });
    }
}

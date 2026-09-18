<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Sales, purchase and voyage charter contracts behind the MV Aurora operation.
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
                ),
                new ContractData(
                    type: ContractType::Sales, reference: 'ATL-ISC-2026-112', status: ContractStatus::Active, counterparty: $party('Iskenderun Steel Works'),
                    laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                    notes: 'CFR Iskenderun, outturn weight at the discharge port governs. Payment against documents.',
                    commodity: $coal, contractDate: $now->subDays(70)->startOfDay(), incoterm: Incoterm::CFR, loadPort: $taranto, dischargePort: $iskenderun,
                    quantity: '18500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                ),
                new ContractData(
                    type: ContractType::VoyageCharter, reference: 'CP-AURORA-2026-07', status: ContractStatus::Active, counterparty: $party('Aurora Maritime'),
                    notes: 'Gencon 94 terms. Freight 18.50 USD/t on bill of lading quantity, demurrage per day pro rata. No Incoterm or cargo price: a charter buys carriage, not goods.',
                    commodity: $coal, contractDate: $now->subDays(60)->startOfDay(), loadPort: $taranto, dischargePort: $iskenderun,
                    laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                    quantity: '18500', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    dischargeRate: '8000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                    demurrageRatePerDay: '18000', despatchRatePerDay: '9000', demurrageCurrency: 'USD', claimTimeBarDays: 90,
                ),
            ];

            foreach ($contracts as $data) {
                $links->link($commercial, $save($data), $aurora);
            }
        });
    }
}

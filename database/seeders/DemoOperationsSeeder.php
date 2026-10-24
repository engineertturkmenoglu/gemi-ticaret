<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * The flagship MV Aurora coal operation (Taranto → Iskenderun, 18,500 t) currently discharging, the MV Levant Star
 * that has just started, and a wheat cargo that intentionally requires attention.
 */
class DemoOperationsSeeder extends Seeder
{
    public function run(SaveOperation $save, TransitionOperation $transition, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operationsManager = User::query()->where('email', 'operations@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($save, $transition, $operationsManager): void {
            $coal = Commodity::query()->where('name', 'Steam coal')->sole();
            $wheat = Commodity::query()->where('name', 'Wheat')->sole();
            $taranto = Port::query()->where('unlocode', 'ITTAR')->sole();
            $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();
            $novorossiysk = Port::query()->where('unlocode', 'RUNVS')->sole();
            $mersin = Port::query()->where('unlocode', 'TRMER')->sole();
            $party = fn (string $name): Counterparty => Counterparty::query()->where('name', $name)->sole();
            $vessel = fn (string $name): Vessel => Vessel::query()->where('name', $name)->sole();
            $now = CarbonImmutable::now('UTC');

            $aurora = $save($operationsManager, new OperationData(
                commodity: $coal, loadPort: $taranto, dischargePort: $iskenderun, vessel: $vessel('MV Aurora'),
                supplier: $party('Mediterranean Coal Trading'), buyer: $party('Iskenderun Steel Works'), agent: $party('Hatay Port Agency'),
                blQuantityValue: '18500', blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $now->subDays(12)->startOfDay(),
                laycanStart: $now->subDays(16)->startOfDay(), laycanEnd: $now->subDays(12)->startOfDay(),
                etaDischarge: $now->subDays(4)->setTime(6, 0), title: 'MV Aurora — steam coal Q3',
            ));
            foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                $transition($operationsManager, $aurora, $status);
            }

            // Just started discharging: berthed this morning, the first trucks are rolling and the yard
            // cannot take cargo off her as fast as the charter party expects — the next demurrage story.
            // Loaded at Taranto eight days before she arrived; the bill is dated the day loading finished.
            $levantEta = $now->subHours(30)->startOfHour();
            $levantBl = $levantEta->subDays(8)->addHours(74);
            $levant = $save($operationsManager, new OperationData(
                commodity: $coal, loadPort: $taranto, dischargePort: $iskenderun, vessel: $vessel('MV Levant Star'),
                supplier: $party('Mediterranean Coal Trading'), buyer: $party('Iskenderun Steel Works'),
                agent: $party('Hatay Port Agency'),
                blQuantityValue: '30250', blQuantityUnit: UnitOfMeasure::MetricTonne,
                blDate: $levantBl->startOfDay(),
                laycanStart: $levantEta->subDays(10)->startOfDay(), laycanEnd: $levantEta->subDays(7)->startOfDay(),
                etaDischarge: $levantEta, title: 'MV Levant Star — steam coal',
            ));
            foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                $transition($operationsManager, $levant, $status);
            }

            // Requires attention: planned without an ETA. The vessel, the ETA and the port agent stay empty on
            // purpose — a spot cargo nobody has fixed yet has none of them, and that is what puts it on the list.
            $wheatOperation = $save($operationsManager, new OperationData(
                commodity: $wheat, loadPort: $novorossiysk, dischargePort: $mersin,
                supplier: $party('Pontus Agri Trading'), buyer: $party('Çukurova Flour Mills'),
                blQuantityValue: '8500', blQuantityUnit: UnitOfMeasure::MetricTonne,
                laycanStart: $now->addDays(9)->startOfDay(), laycanEnd: $now->addDays(16)->startOfDay(),
                title: 'Wheat spot cargo',
            ));
            $transition($operationsManager, $wheatOperation, OperationStatus::Planned);
        });
    }
}

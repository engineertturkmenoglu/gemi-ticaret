<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Load-side quantity evidence for MV Aurora: the bill of lading, the independent load port draft
 * survey (slightly above the BL, as is common) and the ship's figure.
 */
class DemoQuantitiesSeeder extends Seeder
{
    public function run(RecordVesselFigure $record, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operationsManager = User::query()->where('email', 'operations@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($record, $operationsManager): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $surveyor = Counterparty::query()->where('name', 'Levant Survey Services')->sole();
            $blDate = ($aurora->bl_date ?? now()->subDays(12))->toImmutable()->setTime(16, 0);

            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::LoadDraftSurvey, quantity: '18526.400', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate->subHours(3), confidence: DataConfidence::Surveyor, moisturePct: '9.10',
                surveyor: $surveyor, reference: 'LSS-TAR-2291',
            ));
            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::BillOfLading, quantity: '18500', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate, confidence: DataConfidence::Confirmed, moisturePct: '9.10', reference: 'TAR/ISK/0917',
            ));
            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::ShipFigureLoad, quantity: '18478.900', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate->subHours(2), confidence: DataConfidence::Confirmed, notes: 'Vessel experience factor 1.0012 applied by master.',
            ));
        });
    }
}

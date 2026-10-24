<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Actions\SaveVessel;
use App\Domain\Vessel\DTOs\VesselData;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Port;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Fictional vessels, a private discharge jetty and coal tolerance profiles for the demo tenant. IMO numbers are made up but
 * carry valid check digits.
 */
class DemoFleetSeeder extends Seeder
{
    public function run(SaveVessel $saveVessel, SaveToleranceProfile $saveProfile, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($saveVessel, $saveProfile): void {
            // Fictional ships with structurally real identifiers: IMO check digits compute, MMSI carries the
            // flag's own MID (Malta 249, Panama 371, Türkiye 271) and the call sign matches the flag's series.
            $saveVessel(new VesselData(
                name: 'MV Aurora', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9074729'),
                flagCountryCode: 'MT', mmsi: '249876000', callSign: '9HA4512', yearBuilt: 2012,
                deadweight: Quantity::of('56500', UnitOfMeasure::MetricTonne), grossTonnage: 32987,
                notes: 'Supramax, 4 × 30 t cranes with grabs. Self-discharging at Iskenderun.',
            ));
            $saveVessel(new VesselData(
                name: 'MV Levant Star', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9321483'),
                flagCountryCode: 'PA', mmsi: '371450000', callSign: '3EPQ7', yearBuilt: 2008,
                deadweight: Quantity::of('32400', UnitOfMeasure::MetricTonne), grossTonnage: 19814,
                notes: 'Handysize, 4 × 30 t cranes. Regular on the Black Sea – East Mediterranean run.',
            ));
            $saveVessel(new VesselData(
                name: 'MV Ege Trader', type: VesselType::GeneralCargo, imo: ImoNumber::fromString('9302152'),
                flagCountryCode: 'TR', mmsi: '271043210', callSign: 'TCAB7', yearBuilt: 2004,
                deadweight: Quantity::of('13600', UnitOfMeasure::MetricTonne), grossTonnage: 8450,
                notes: 'Single-deck general cargo, box holds, 2 × 30 t cranes. Short-sea work, takes 12,000 t of coal.',
            ));

            // The two ships of the split cargo: one sale delivered by two vessels.
            $saveVessel(new VesselData(
                name: 'MV Toros', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9345128'),
                flagCountryCode: 'TR', mmsi: '271045678', callSign: 'TCAB8', yearBuilt: 2010,
                deadweight: Quantity::of('28900', UnitOfMeasure::MetricTonne), grossTonnage: 17512,
                notes: 'Handysize, 4 × 25 t cranes. First ship on the split coal cargo.',
            ));
            $saveVessel(new VesselData(
                name: 'MV Kilikya', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9256042'),
                flagCountryCode: 'MT', mmsi: '249881234', callSign: '9HA4620', yearBuilt: 2006,
                deadweight: Quantity::of('21300', UnitOfMeasure::MetricTonne), grossTonnage: 13108,
                notes: 'Handysize, grabs only. Second ship on the split coal cargo.',
            ));

            (new Port([
                'name' => 'Iskenderun Steel Works Jetty',
                'country_code' => 'TR',
                'timezone' => 'Europe/Istanbul',
                'latitude' => '36.701200',
                'longitude' => '36.204400',
            ]))->save();

            // Coal from Taranto to Iskenderun: operation-level outturn allowance and per-truck tolerance.
            $coal = Commodity::query()->whereNull('company_id')->where('name', 'Steam coal')->sole();
            $taranto = Port::query()->whereNull('company_id')->where('unlocode', 'ITTAR')->sole();
            $iskenderun = Port::query()->whereNull('company_id')->where('unlocode', 'TRISK')->sole();

            $saveProfile(new ToleranceProfileData(ToleranceScope::Operation, '0.2500', '0.5000', $coal, $taranto, $iskenderun, notes: 'Outturn vs BL per sales contract'));
            $saveProfile(new ToleranceProfileData(ToleranceScope::Leg, '0.0000', '0.5000', $coal, minimumTolerance: Quantity::of('200', UnitOfMeasure::Kilogram), notes: 'Weighbridge accuracy per truck'));

            // The other cargo families the desk trades or quotes: what each is expected to lose and how much
            // difference the contracts allow before it becomes a claim.
            $commodity = fn (string $name): Commodity => Commodity::query()->whereNull('company_id')->where('name', $name)->sole();
            $novorossiysk = Port::query()->whereNull('company_id')->where('unlocode', 'RUNVS')->sole();
            $mersin = Port::query()->whereNull('company_id')->where('unlocode', 'TRMER')->sole();
            foreach ([
                ['Wheat', ToleranceScope::Operation, '0.1500', '0.3000', $novorossiysk, $mersin, null, 'Outturn vs BL, GAFTA 49: handling and dust loss'],
                ['Wheat', ToleranceScope::Leg, '0.0000', '0.4000', null, null, Quantity::of('150', UnitOfMeasure::Kilogram), 'Weighbridge accuracy per truck'],
                ['Iron ore fines', ToleranceScope::Operation, '0.2000', '0.5000', null, null, null, 'Draft survey accuracy on a wet cargo'],
                ['Iron ore fines', ToleranceScope::Leg, '0.0000', '0.5000', null, null, Quantity::of('250', UnitOfMeasure::Kilogram), 'Weighbridge accuracy per truck'],
                ['Urea, bagged 50 kg', ToleranceScope::Operation, '0.0500', '0.2000', null, null, null, 'Torn bags swept and re-bagged; count governs'],
                ['Steel coils', ToleranceScope::Operation, '0.0000', '0.0000', null, null, null, 'Every coil is numbered: any missing coil is a claim'],
                ['Gasoil', ToleranceScope::Operation, '0.1500', '0.3000', null, null, null, 'Ship vs shore at 15 °C, ASTM 54B'],
                ['Containerized general cargo', ToleranceScope::Operation, '0.0000', '0.0000', null, null, null, 'Container count and seal integrity'],
                ['Project cargo (heavy lift)', ToleranceScope::Operation, '0.0000', '0.0000', null, null, null, 'Piece by piece against the packing list'],
            ] as [$name, $scope, $loss, $tolerance, $from, $to, $minimum, $notes]) {
                $saveProfile(new ToleranceProfileData($scope, $loss, $tolerance, $commodity($name), $from, $to, minimumTolerance: $minimum, notes: $notes));
            }
        });
    }
}

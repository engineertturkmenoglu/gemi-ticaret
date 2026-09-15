<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Actions\SaveVessel;
use App\Domain\Vessel\DTOs\VesselData;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Company;
use App\Models\Port;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Fictional vessels and a private discharge jetty for the demo tenant. IMO numbers are made up but
 * carry valid check digits.
 */
class DemoFleetSeeder extends Seeder
{
    public function run(SaveVessel $saveVessel, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($saveVessel): void {
            $saveVessel(new VesselData(
                name: 'MV Aurora', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9074729'),
                flagCountryCode: 'MT', callSign: '9HA4512', yearBuilt: 2012,
                deadweight: Quantity::of('56500', UnitOfMeasure::MetricTonne), grossTonnage: 32987,
            ));
            $saveVessel(new VesselData(
                name: 'MV Levant Star', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9321483'),
                flagCountryCode: 'PA', yearBuilt: 2008, deadweight: Quantity::of('32400', UnitOfMeasure::MetricTonne),
            ));
            $saveVessel(new VesselData(
                name: 'MV Ege Trader', type: VesselType::GeneralCargo, flagCountryCode: 'TR', yearBuilt: 2004,
                deadweight: Quantity::of('8750', UnitOfMeasure::MetricTonne),
            ));

            (new Port([
                'name' => 'Iskenderun Steel Works Jetty',
                'country_code' => 'TR',
                'timezone' => 'Europe/Istanbul',
                'latitude' => '36.701200',
                'longitude' => '36.204400',
            ]))->save();
        });
    }
}

<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cargo\Actions\SaveCommodity;
use App\Domain\Cargo\DTOs\CommodityData;
use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Global commodity templates covering each cargo family (SPEC §3). Idempotent.
 */
class ReferenceCommoditiesSeeder extends Seeder
{
    public function run(SaveCommodity $save, TenantContext $tenant): void
    {
        $templates = [
            new CommodityData('Steam coal', CargoType::BulkDry, PrimaryMeasure::Weight, UnitOfMeasure::MetricTonne, qualityTracked: true, moistureGoverned: true, hsCode: '2701.12'),
            new CommodityData('Iron ore fines', CargoType::BulkDry, PrimaryMeasure::Weight, UnitOfMeasure::MetricTonne, qualityTracked: true, moistureGoverned: true, hsCode: '2601.11'),
            new CommodityData('Wheat', CargoType::BulkDry, PrimaryMeasure::Weight, UnitOfMeasure::MetricTonne, qualityTracked: true, hsCode: '1001.99'),
            new CommodityData('Urea, bagged 50 kg', CargoType::Bagged, PrimaryMeasure::Piece, UnitOfMeasure::Piece, secondaryMeasures: [PrimaryMeasure::Weight], hsCode: '3102.10'),
            new CommodityData('Steel coils', CargoType::Breakbulk, PrimaryMeasure::Piece, UnitOfMeasure::Piece, secondaryMeasures: [PrimaryMeasure::Weight], hsCode: '7208.37'),
            new CommodityData('Gasoil', CargoType::BulkLiquid, PrimaryMeasure::Volume, UnitOfMeasure::CubicMetre, secondaryMeasures: [PrimaryMeasure::Weight], qualityTracked: true, hsCode: '2710.19'),
            new CommodityData('Containerized general cargo', CargoType::Containerized, PrimaryMeasure::Container, UnitOfMeasure::Piece),
            new CommodityData('Project cargo (heavy lift)', CargoType::Project, PrimaryMeasure::Piece, UnitOfMeasure::Piece, secondaryMeasures: [PrimaryMeasure::Weight]),
        ];

        $tenant->runAsSystem(function () use ($templates, $save): void {
            foreach ($templates as $data) {
                $existing = Commodity::query()->whereNull('company_id')->where('name', $data->name)->first();
                $save($data, $existing);
            }
        });
    }
}

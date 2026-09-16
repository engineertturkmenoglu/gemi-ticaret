<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Anomaly\Services\AnomalyDetectionTrigger;
use App\Domain\Identity\Actions\SyncPermissionCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(SyncPermissionCatalog $syncPermissions): void
    {
        $syncPermissions();
        $this->call([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);

        if (! app()->isProduction()) {
            // Detect anomalies once for the finished demo data instead of after every seeded record.
            AnomalyDetectionTrigger::paused(fn () => $this->call([DemoCompanySeeder::class, DemoCounterpartiesSeeder::class, DemoFleetSeeder::class, DemoOperationsSeeder::class, DemoContractsSeeder::class, DemoSofSeeder::class, DemoQuantitiesSeeder::class, DemoLogisticsSeeder::class, DemoTripsSeeder::class, DemoLaytimeSeeder::class]));
            Artisan::call('cargoflow:detect-anomalies');
            $this->call(DemoCasesSeeder::class);
            // Finance data last: it reads the claims and tariffs, and its own exceptions are detected afterwards.
            AnomalyDetectionTrigger::paused(fn () => $this->call(DemoFinanceSeeder::class));
            Artisan::call('cargoflow:detect-anomalies');
        }
    }
}

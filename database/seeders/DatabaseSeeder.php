<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Actions\SyncPermissionCatalog;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(SyncPermissionCatalog $syncPermissions): void
    {
        $syncPermissions();
        $this->call([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);

        if (! app()->isProduction()) {
            $this->call([DemoCompanySeeder::class, DemoCounterpartiesSeeder::class, DemoFleetSeeder::class, DemoOperationsSeeder::class, DemoContractsSeeder::class, DemoSofSeeder::class, DemoQuantitiesSeeder::class, DemoLogisticsSeeder::class, DemoTripsSeeder::class]);
        }
    }
}

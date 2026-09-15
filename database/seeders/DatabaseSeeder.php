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

        if (! app()->isProduction()) {
            $this->call([DemoCompanySeeder::class, DemoCounterpartiesSeeder::class]);
        }
    }
}

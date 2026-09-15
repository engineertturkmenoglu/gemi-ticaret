<?php

declare(strict_types=1);

use App\Domain\Identity\Actions\SyncPermissionCatalog;
use Illuminate\Database\Migrations\Migration;

/**
 * Reference data: the permission catalog and system roles must exist for the application to work.
 * Later catalog changes are applied by `cargoflow:sync-permissions` on deploy.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(SyncPermissionCatalog::class)();
    }

    public function down(): void
    {
        // Dropped with the permission tables.
    }
};

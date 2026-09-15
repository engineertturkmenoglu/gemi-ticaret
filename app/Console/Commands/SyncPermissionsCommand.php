<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Actions\SyncPermissionCatalog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('cargoflow:sync-permissions')]
#[Description('Sync the code-defined permission catalog and system roles to the database (run on every deploy)')]
final class SyncPermissionsCommand extends Command
{
    public function handle(SyncPermissionCatalog $sync): int
    {
        $result = $sync();

        $this->components->info(sprintf(
            'Permission catalog synced: %d permissions, %d retired, %d system roles.',
            $result['permissions'],
            $result['removed'],
            $result['system_roles'],
        ));

        return self::SUCCESS;
    }
}

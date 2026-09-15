<?php

declare(strict_types=1);

namespace Tests\Feature\Cargo;

use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Strategies\LiquidVolume\LiquidVolumeReconciliation;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class StrategyRegistryTest extends TestCase
{
    #[Test]
    public function the_liquid_volume_stub_is_not_registered_with_the_engine(): void
    {
        $registered = iterator_to_array($this->app->tagged('reconciliation.strategies'));

        $this->assertNotContains(LiquidVolumeReconciliation::class, array_map(fn (object $s) => $s::class, $registered));
        $this->assertInstanceOf(ReconciliationEngine::class, $this->app->make(ReconciliationEngine::class));
    }
}

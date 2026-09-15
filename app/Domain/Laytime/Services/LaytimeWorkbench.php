<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Services;

use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\ValueObjects\LaytimeResult;
use App\Domain\Laytime\ValueObjects\LoadedLaytime;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Operation;

/**
 * Live laytime for display: the loaded inputs and the result, or what is missing.
 */
final readonly class LaytimeWorkbench
{
    public function __construct(
        private LaytimeInputsLoader $loader,
        private LaytimeCalculator $calculator,
    ) {}

    /**
     * @return array{loaded: LoadedLaytime|null, result: LaytimeResult|null, missing: list<string>}
     */
    public function for(Operation $operation, PortSide $side = PortSide::Discharge): array
    {
        try {
            $loaded = $this->loader->load($operation, $side);

            return ['loaded' => $loaded, 'result' => $this->calculator->calculate($loaded->inputs), 'missing' => []];
        } catch (LaytimeNotPossible $e) {
            return ['loaded' => null, 'result' => null, 'missing' => $e->missing];
        }
    }
}

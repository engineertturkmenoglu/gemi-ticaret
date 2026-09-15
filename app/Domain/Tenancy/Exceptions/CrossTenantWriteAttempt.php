<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use LogicException;

final class CrossTenantWriteAttempt extends LogicException
{
    public static function forModel(string $model, int|string|null $attempted, ?int $current): self
    {
        return new self(sprintf(
            'Refusing to write [%s] for company [%s] while tenant context is company [%s].',
            $model,
            (string) $attempted,
            (string) $current,
        ));
    }

    public static function reassignment(string $model): self
    {
        return new self("Refusing to move [{$model}] to another company.");
    }
}

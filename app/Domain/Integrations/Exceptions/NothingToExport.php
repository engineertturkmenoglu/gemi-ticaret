<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Exceptions;

use RuntimeException;

/**
 * Every settled record in that period has already left for the ERP. Sending an empty batch would only teach a
 * receiving system to ignore us.
 */
final class NothingToExport extends RuntimeException
{
    public string $translationKey = 'integrations.erp.nothing';
}

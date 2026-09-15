<?php

declare(strict_types=1);

namespace App\Domain\Money\Exceptions;

use InvalidArgumentException;

final class InvalidExchangeRate extends InvalidArgumentException {}

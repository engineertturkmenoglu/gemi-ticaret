<?php

declare(strict_types=1);

namespace App\Domain\Document\Exceptions;

use RuntimeException;

final class DocumentIntegrityViolation extends RuntimeException {}

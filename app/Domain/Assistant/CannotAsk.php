<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use RuntimeException;

/** A question that can't be asked now (too long, daily limit, still answering). Shown as it is. */
final class CannotAsk extends RuntimeException {}

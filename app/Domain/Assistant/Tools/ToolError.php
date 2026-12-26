<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use RuntimeException;

/** A lookup that couldn't run as asked. The message goes back to Claude, so it can try again. */
final class ToolError extends RuntimeException {}

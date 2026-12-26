<?php

declare(strict_types=1);

namespace App\Domain\Assistant;

use RuntimeException;

/** No reply could be had from Claude. The message is shown to the panel user as it is. */
final class AssistantUnavailable extends RuntimeException {}

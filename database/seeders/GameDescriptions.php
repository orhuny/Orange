<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * The starting catalogue description of a game, by its code (database/data/game-descriptions.php).
 * Seeders use it for the games they create; after that the text is edited in the admin panel.
 */
final class GameDescriptions
{
    /** @var array<string, string>|null */
    private static ?array $copy = null;

    public static function for(string $code): ?string
    {
        if (self::$copy === null) {
            /** @var array<string, string> $copy */
            $copy = require database_path('data/game-descriptions.php');
            self::$copy = $copy;
        }

        return self::$copy[$code] ?? null;
    }
}

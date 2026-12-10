<?php

declare(strict_types=1);

namespace Database\Seeders;

/**
 * The starting catalogue description of a game, by its code: English in
 * database/data/game-descriptions.php, the other languages in game-descriptions.{language}.php.
 * Seeders use it for the games they create; after that the text is edited in the admin panel.
 */
final class GameDescriptions
{
    /** @var array<string, string>|null */
    private static ?array $copy = null;

    /** @var array<string, array<string, string>>|null language => code => text */
    private static ?array $translations = null;

    public static function for(string $code): ?string
    {
        if (self::$copy === null) {
            /** @var array<string, string> $copy */
            $copy = require database_path('data/game-descriptions.php');
            self::$copy = $copy;
        }

        return self::$copy[$code] ?? null;
    }

    /** @return array<string, string> the game's description in the other languages, by language */
    public static function translations(string $code): array
    {
        if (self::$translations === null) {
            self::$translations = [];
            foreach (glob(database_path('data/game-descriptions.*.php')) ?: [] as $file) {
                /** @var array<string, string> $texts */
                $texts = require $file;
                self::$translations[explode('.', basename($file))[1]] = $texts;
            }
        }

        $found = [];
        foreach (self::$translations as $language => $texts) {
            if (isset($texts[$code])) {
                $found[$language] = $texts[$code];
            }
        }

        return $found;
    }
}

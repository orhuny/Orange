<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Operator\Models\Operator;
use Illuminate\Http\Request;

/**
 * The language a player sees the lobby and the games in.
 *
 * The operator's launch request names it (`language`, per player); without one, or with one
 * we don't offer, the operator's own default (config.language); else English. The words are
 * kept by area in lang/ui/{area}/{code}.json, keyed by the English text itself: Blade uses
 * them through __(), and a page's scripts through the `__()` the i18n partial gives them
 * (resources/views/play/i18n.blade.php, public/js/orange/i18n.js).
 */
final class PlayerLanguage
{
    /** ISO 639-2 codes some operators send, for the languages we offer. */
    private const ALIASES = ['eng' => 'en', 'tur' => 'tr'];

    /** @var array<string, array<string, string>> words already read, by "{area}/{code}" */
    private static array $loaded = [];

    /** @return array<string, string> code => the language's own name */
    public static function supported(): array
    {
        $supported = config('games.languages.supported', ['en' => 'English']);

        return is_array($supported) && $supported !== [] ? array_map('strval', $supported) : ['en' => 'English'];
    }

    public static function default(): string
    {
        $default = self::normalize(config('games.languages.default'));

        return $default ?? array_key_first(self::supported());
    }

    /**
     * One of the codes we offer for what an operator sent ("tr", "TR", "tr-TR", "tr_TR",
     * "tur"), or null when we don't offer that language.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $code = strtolower((string) preg_split('/[-_]/', trim($value))[0]);
        $code = self::ALIASES[$code] ?? $code;

        return array_key_exists($code, self::supported()) ? $code : null;
    }

    /** The language a launch plays in: the one it asked for, else the operator's, else the default. */
    public static function resolve(?string $requested, ?Operator $operator = null): string
    {
        return self::normalize($requested)
            ?? self::normalize($operator?->defaultLanguage())
            ?? self::default();
    }

    /**
     * A page's language from its URL (?lang=): Orange's host pages put it on the game frame
     * they open, and keep it on their own URL for a reload; an operator embedding a game page
     * itself adds it the same way.
     */
    public static function fromRequest(Request $request): string
    {
        return self::normalize($request->query('lang')) ?? self::default();
    }

    /** Makes $code the language __() answers in for the rest of this request. */
    public static function use(string $code): string
    {
        $code = self::normalize($code) ?? self::default();
        app()->setLocale($code);

        return $code;
    }

    /** The language __() currently answers in (always one we offer). */
    public static function current(): string
    {
        return self::normalize(app()->getLocale()) ?? self::default();
    }

    /**
     * The words a page's scripts translate with, from the given areas (lang/ui/{area}): none
     * for English, whose words are the keys themselves.
     *
     * @param  list<string>  $areas
     * @return array<string, string>
     */
    public static function strings(string $code, array $areas): array
    {
        $strings = [];
        foreach ($areas as $area) {
            $strings = array_merge($strings, self::area($area, $code));
        }

        return $strings;
    }

    /** @return array<string, string> */
    public static function area(string $area, string $code): array
    {
        $key = "{$area}/{$code}";
        if (! array_key_exists($key, self::$loaded)) {
            $file = lang_path("ui/{$area}/{$code}.json");
            $words = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
            self::$loaded[$key] = is_array($words)
                ? array_filter($words, fn (mixed $value, mixed $text): bool => is_string($text) && is_string($value) && $value !== '', ARRAY_FILTER_USE_BOTH)
                : [];
        }

        return self::$loaded[$key];
    }

    /** @return list<string> every area of words (lang/ui/*) */
    public static function areas(): array
    {
        $dirs = glob(lang_path('ui/*'), GLOB_ONLYDIR) ?: [];

        return array_map('basename', $dirs);
    }
}

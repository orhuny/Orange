<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

/**
 * Exact money arithmetic for reports. Amounts are decimal strings at 8 dp, as stored
 * (decimal(18,8)); bcmath only, never floats.
 */
final class Money
{
    public const ZERO = '0.00000000';

    /**
     * An amount or an aggregate as the database returned it, at 8 dp. Postgres gives SUM()
     * of a numeric column as an exact string; SQLite (tests, local runs) may give a float.
     */
    public static function of(mixed $value): string
    {
        if ($value === null || $value === '') {
            return self::ZERO;
        }
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
            return bcadd($value, '0', 8);
        }
        if (is_int($value) || is_float($value) || is_numeric($value)) {
            return number_format((float) $value, 8, '.', '');
        }

        return self::ZERO;
    }

    public static function add(string $a, string $b): string
    {
        return bcadd($a, $b, 8);
    }

    public static function sub(string $a, string $b): string
    {
        return bcsub($a, $b, 8);
    }

    public static function isZero(string $a): bool
    {
        return bccomp($a, '0', 8) === 0;
    }

    /** Wins as a percentage of stake, rounded to 2 dp ("96.47"); null without stake. */
    public static function rtp(string $wins, string $stake): ?string
    {
        if (bccomp($stake, '0', 8) <= 0) {
            return null;
        }

        return self::round(bcdiv(bcmul($wins, '100', 12), $stake, 12), 2);
    }

    /** Half away from zero, e.g. round("96.465", 2) = "96.47". */
    public static function round(string $value, int $decimals): string
    {
        $half = '0.'.str_repeat('0', $decimals).'5';

        return bcadd($value, str_starts_with($value, '-') ? '-'.$half : $half, $decimals);
    }

    /** For a CSV cell: exact, with trailing zeros past the cents dropped ("12.50", "0.3495"). */
    public static function plain(string $amount): string
    {
        $amount = self::of($amount);
        [$whole, $fraction] = explode('.', $amount) + [1 => ''];
        $fraction = rtrim($fraction, '0');

        return $whole.'.'.str_pad($fraction, 2, '0');
    }

    /** For the screen: grouped thousands, 2 dp ("1,234.50"). */
    public static function display(?string $amount): string
    {
        return $amount === null ? '—' : number_format((float) $amount, 2);
    }
}

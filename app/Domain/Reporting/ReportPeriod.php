<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Whole UTC days, both ends included: [from 00:00, the day after until 00:00). Timestamps
 * are compared as a half-open range so an index on the column can be used.
 */
final readonly class ReportPeriod
{
    private function __construct(public CarbonImmutable $from, public CarbonImmutable $until) {}

    /** From the page's date pickers; a missing or unreadable date falls back to the last 7 days. */
    public static function fromInput(mixed $from, mixed $until): self
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();
        $until = self::date($until) ?? $today;
        $from = self::date($from) ?? $until->subDays(6);

        return $from->greaterThan($until) ? new self($until, $from) : new self($from, $until);
    }

    /** The first moment of the period. */
    public function start(): CarbonImmutable
    {
        return $this->from;
    }

    /** The first moment after the period. */
    public function end(): CarbonImmutable
    {
        return $this->until->addDay();
    }

    public function label(): string
    {
        return $this->from->equalTo($this->until)
            ? $this->from->format('j M Y')
            : $this->from->format('j M Y').' – '.$this->until->format('j M Y');
    }

    /** For a file name: 2026-12-01_2026-12-15. */
    public function slug(): string
    {
        return $this->from->toDateString().'_'.$this->until->toDateString();
    }

    /**
     * SQL that turns a timestamp column into its UTC day ("2026-12-15") or month ("2026-12").
     * Postgres in production; SQLite (tests, local runs) has no to_char.
     */
    public static function bucketSql(string $column, string $unit): string
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';

        return match ($unit) {
            'month' => $sqlite ? "strftime('%Y-%m', {$column})" : "to_char({$column} AT TIME ZONE 'UTC', 'YYYY-MM')",
            default => $sqlite ? "strftime('%Y-%m-%d', {$column})" : "to_char({$column} AT TIME ZONE 'UTC', 'YYYY-MM-DD')",
        };
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'UTC')->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }
}

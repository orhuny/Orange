<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Game\Models\Game;
use App\Domain\Operator\Models\Operator;
use App\Domain\Reporting\Money;
use App\Domain\Reporting\ReportPeriod;
use App\Models\User;
use App\Support\AccessControl;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * One lookup the assistant may run. Every lookup is read-only and hands back totals only:
 * never a player, a player's id or a single bet, because what it returns is sent to Claude.
 *
 * Each one needs the panel permission of the page it mirrors, and operator users only ever
 * get their own operator's figures (the same rules as the panel's own pages).
 */
abstract class Tool
{
    /** The name Claude calls it by. */
    abstract public function name(): string;

    /** What it does and what its figures mean, for Claude. */
    abstract protected function description(): string;

    /** @return array<string, array<string, mixed>> JSON Schema properties of its input */
    abstract protected function properties(): array;

    /** The panel permission it needs. */
    abstract public function permission(): string;

    /**
     * Runs the lookup for the user.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> totals only
     *
     * @throws ToolError when the input can't be used
     */
    abstract public function run(array $input, User $user): array;

    /**
     * A few words for the chat about what was looked up, e.g. "Financial totals by game, 1–7 Dec 2026".
     *
     * @param  array<string, mixed>  $input
     */
    abstract public function label(array $input): string;

    /** @return list<string> */
    protected function required(): array
    {
        return [];
    }

    /** The tool as the API takes it. */
    public function definition(): array
    {
        $properties = $this->properties();

        return [
            'name' => $this->name(),
            'description' => $this->description(),
            'input_schema' => [
                'type' => 'object',
                'properties' => $properties === [] ? new stdClass : $properties,
                'required' => $this->required(),
                'additionalProperties' => false,
            ],
            'strict' => true,
        ];
    }

    // ---- Inputs shared by several lookups ------------------------------------------------------

    /** @return array<string, array<string, mixed>> */
    protected static function periodProperties(): array
    {
        return [
            'from' => ['type' => 'string', 'description' => 'First day of the period, YYYY-MM-DD (UTC). Default: 6 days before "until".'],
            'until' => ['type' => 'string', 'description' => 'Last day of the period, included, YYYY-MM-DD (UTC). Default: today.'],
        ];
    }

    /** @return array<string, mixed> */
    protected static function operatorProperty(): array
    {
        return ['type' => 'string', 'description' => 'Only this operator: its name or slug, as list_operators gives them. Leave out for every operator.'];
    }

    /** @return array<string, mixed> */
    protected static function gameProperty(): array
    {
        return ['type' => 'string', 'description' => 'Only this game: its name or code, as game_settings gives them. Leave out for every game.'];
    }

    /** @return array<string, mixed> */
    protected static function currencyProperty(): array
    {
        return ['type' => 'string', 'description' => 'Only this currency code, e.g. EUR or TRY. Leave out for every currency (each still on its own rows).'];
    }

    /**
     * Whole UTC days, both ends included.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function period(array $input): ReportPeriod
    {
        foreach (['from', 'until'] as $key) {
            $value = $input[$key] ?? null;
            if ($value !== null && $value !== '' && (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1)) {
                throw new ToolError("\"{$key}\" must be a date written YYYY-MM-DD.");
            }
        }

        $period = ReportPeriod::fromInput($input['from'] ?? null, $input['until'] ?? null);
        $days = (int) $period->from->diffInDays($period->until) + 1;
        $max = (int) config('assistant.max_days', 400);
        if ($days > $max) {
            throw new ToolError("A period may cover at most {$max} days; this one covers {$days}.");
        }

        return $period;
    }

    /** @return array{from: string, until: string} */
    protected static function periodOut(ReportPeriod $period): array
    {
        return ['from' => $period->from->toDateString(), 'until' => $period->until->toDateString()];
    }

    /** "1–7 Dec 2026" for a chat label; invalid dates read as the default period. */
    protected static function periodLabel(array $input): string
    {
        try {
            return self::period($input)->label();
        } catch (ToolError) {
            return 'an invalid period';
        }
    }

    /**
     * The operator to report on: an operator user's own, whatever they asked for; else the one
     * named, or null for every operator.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function operator(array $input, User $user): ?Operator
    {
        $asked = self::text($input['operator'] ?? null);

        if ($user->operator_id !== null) {
            $own = Operator::query()->find($user->operator_id);
            if ($own === null) {
                throw new ToolError('Your operator no longer exists.');
            }
            if ($asked !== null && ! self::sameName($asked, [$own->name, $own->slug])) {
                throw new ToolError("You can only see your own operator ({$own->name}).");
            }

            return $own;
        }

        if ($asked === null) {
            return null;
        }

        $match = Operator::query()
            ->where(fn ($q) => $q->whereRaw('lower(slug) = ?', [mb_strtolower($asked)])->orWhereRaw('lower(name) = ?', [mb_strtolower($asked)]))
            ->first();

        return $match ?? throw new ToolError("No operator is called \"{$asked}\". list_operators gives their names.");
    }

    /**
     * The game named, if this user may see it; null when none was named.
     *
     * @param  array<string, mixed>  $input
     */
    protected static function game(array $input): ?Game
    {
        $asked = self::text($input['game'] ?? null);
        if ($asked === null) {
            return null;
        }

        $lower = mb_strtolower($asked);
        $match = AccessControl::scopeGamesToOperator(Game::query())
            ->where(fn ($q) => $q->whereRaw('lower(games.code) = ?', [$lower])
                ->orWhereRaw('lower(games.slug) = ?', [$lower])
                ->orWhereRaw('lower(games.name) = ?', [$lower]))
            ->first();

        return $match ?? throw new ToolError("No game you can see is called \"{$asked}\". game_settings lists them.");
    }

    /** @param  array<string, mixed>  $input */
    protected static function currency(array $input): ?string
    {
        $currency = self::text($input['currency'] ?? null);
        if ($currency === null) {
            return null;
        }
        if (preg_match('/^[A-Za-z0-9]{1,8}$/', $currency) !== 1) {
            throw new ToolError("\"{$currency}\" is not a currency code.");
        }

        return strtoupper($currency);
    }

    /**
     * One of the allowed values, or the default when left out.
     *
     * @param  list<string>  $allowed
     */
    protected static function choice(mixed $value, array $allowed, string $default, string $name): string
    {
        if ($value === null || $value === '') {
            return $default;
        }
        if (! is_string($value) || ! in_array($value, $allowed, true)) {
            throw new ToolError("\"{$name}\" must be one of: ".implode(', ', $allowed).'.');
        }

        return $value;
    }

    protected static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /** An amount for Claude: exact, without trailing zeros past the cents. */
    protected static function amount(?string $value): ?string
    {
        return $value === null ? null : Money::plain($value);
    }

    protected static function maxRows(): int
    {
        return max(1, (int) config('assistant.max_rows', 100));
    }

    /** An enum column's value ("active"), or the plain string. */
    protected static function enumValue(mixed $value): ?string
    {
        return $value instanceof \BackedEnum ? (string) $value->value : ($value === null ? null : (string) $value);
    }

    protected static function date(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value)->toDateString();
    }

    /** @param  list<string|null>  $names */
    private static function sameName(string $asked, array $names): bool
    {
        foreach ($names as $name) {
            if ($name !== null && mb_strtolower($name) === mb_strtolower($asked)) {
                return true;
            }
        }

        return false;
    }
}

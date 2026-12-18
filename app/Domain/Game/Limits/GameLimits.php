<?php

declare(strict_types=1);

namespace App\Domain\Game\Limits;

use App\Domain\Game\Engines\Contracts\RoundBasedEngine;
use App\Domain\Game\Engines\EngineRegistry;
use App\Domain\Game\Enums\GameAccess;
use App\Domain\Game\Exceptions\CurrencyNotSupported;
use App\Domain\Game\Exceptions\GameNotAvailable;
use App\Domain\Game\Exceptions\StakeOutsideLimits;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Models\OperatorGameLimit;
use App\Domain\Operator\Models\Operator;

/**
 * Whether an operator's players may play a game, and with which limits.
 *
 * - The game must be active, and open to the operator: access=all unless an
 *   operator_game row disables it, access=listed only with an enabled row.
 * - A game with no game_limits rows accepts any currency without limits (crash,
 *   until rows are added); otherwise a currency needs its own row.
 * - Operator limits can only tighten: the stricter value of the two always wins.
 */
final class GameLimits
{
    public function __construct(private readonly EngineRegistry $engines) {}

    /**
     * @throws GameNotAvailable
     * @throws CurrencyNotSupported
     */
    public function for(Game $game, Operator $operator, string $currency): EffectiveLimits
    {
        $currency = strtoupper($currency);
        $operatorGame = OperatorGame::query()
            ->where('operator_id', $operator->id)
            ->where('game_id', $game->id)
            ->first();

        $this->assertPlayable($game, $operatorGame);

        $gameLimits = GameLimit::query()->where('game_id', $game->id)->get();
        $limit = $gameLimits->firstWhere('currency', $currency);

        // Only round-based games (crash) may run without limit rows, as they always have; an
        // instant or session game without them would take any currency with uncapped wins.
        $unlimitedAllowed = $this->engines->has($game->engineType()) && $this->engines->forGame($game) instanceof RoundBasedEngine;
        if (($gameLimits->isNotEmpty() || ! $unlimitedAllowed) && ! $limit instanceof GameLimit) {
            throw CurrencyNotSupported::for($game, $currency);
        }

        $own = $operatorGame === null ? null : OperatorGameLimit::query()
            ->where('operator_game_id', $operatorGame->id)
            ->where('currency', $currency)
            ->first();

        return self::combine($currency, $limit, $own);
    }

    /**
     * The game's limits for a currency tightened by the operator's (either may be absent). The
     * default bet is the operator's if it set one, else the game's, kept inside the limits (an
     * operator's tighter range may leave the game's default outside it).
     */
    public static function combine(string $currency, ?GameLimit $limit, ?OperatorGameLimit $own): EffectiveLimits
    {
        $minBet = self::higher(self::decimal($limit?->min_bet), self::decimal($own?->min_bet));
        $maxBet = self::lower(self::decimal($limit?->max_bet), self::decimal($own?->max_bet));
        $defaultBet = self::decimal($own?->default_bet) ?? self::decimal($limit?->default_bet);

        return new EffectiveLimits(
            currency: $currency,
            minBet: $minBet,
            maxBet: $maxBet,
            maxWin: self::lower(self::decimal($limit?->max_win), self::decimal($own?->max_win)),
            defaultBet: $defaultBet === null ? null : self::lower(self::higher($defaultBet, $minBet), $maxBet),
        );
    }

    /**
     * Whether the operator plays the game directly (launch, lobby, /play-api): only when its
     * operator_game row says so. Relay operators place their bets themselves, so Orange must
     * never start bets — and debit their wallet — on their behalf.
     */
    public static function isDirectPlay(Game $game, ?OperatorGame $operatorGame): bool
    {
        $settings = $operatorGame?->getAttribute('settings');

        return $operatorGame !== null && $operatorGame->enabled
            && is_array($settings) && ($settings['play_mode'] ?? null) === 'direct';
    }

    /** @throws GameNotAvailable unless the operator plays the game directly */
    public function assertDirectPlay(Game $game, Operator $operator): void
    {
        $operatorGame = OperatorGame::query()->where('operator_id', $operator->id)->where('game_id', $game->id)->first();

        if (! self::isEnabledFor($game, $operatorGame)) {
            throw GameNotAvailable::notEnabled($game);
        }
        if (! self::isDirectPlay($game, $operatorGame)) {
            throw GameNotAvailable::directPlayNotEnabled($game);
        }
    }

    /** Whether the game is open to the operator (ignoring its status). */
    public static function isEnabledFor(Game $game, ?OperatorGame $operatorGame): bool
    {
        return $game->getAttribute('access') === GameAccess::All
            ? $operatorGame === null || $operatorGame->enabled
            : $operatorGame !== null && $operatorGame->enabled;
    }

    /** @throws StakeOutsideLimits */
    public function assertStake(EffectiveLimits $limits, string $amount): void
    {
        if ($limits->minBet !== null && bccomp($amount, $limits->minBet, 8) < 0) {
            throw StakeOutsideLimits::belowMin($limits);
        }

        if ($limits->maxBet !== null && bccomp($amount, $limits->maxBet, 8) > 0) {
            throw StakeOutsideLimits::aboveMax($limits);
        }

        // A stake at or above the max win could only ever "win" back less than it cost.
        if ($limits->maxWin !== null && bccomp($amount, $limits->maxWin, 8) >= 0) {
            throw StakeOutsideLimits::notBelowMaxWin($limits);
        }
    }

    /** @throws GameNotAvailable */
    private function assertPlayable(Game $game, ?OperatorGame $operatorGame): void
    {
        if (! $game->isActive()) {
            throw GameNotAvailable::unavailable($game);
        }

        if (! self::isEnabledFor($game, $operatorGame)) {
            throw GameNotAvailable::notEnabled($game);
        }
    }

    private static function decimal(mixed $value): ?string
    {
        return $value === null ? null : bcadd((string) $value, '0', 8);
    }

    private static function higher(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return bccomp($a, $b, 8) >= 0 ? $a : $b;
    }

    private static function lower(?string $a, ?string $b): ?string
    {
        if ($a === null || $b === null) {
            return $a ?? $b;
        }

        return bccomp($a, $b, 8) <= 0 ? $a : $b;
    }
}

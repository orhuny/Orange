<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Game\Engines\EngineRegistry;
use App\Domain\Game\Limits\GameLimits;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Models\OperatorGameLimit;
use App\Models\User;
use App\Support\AccessControl;
use Throwable;

/**
 * Games and their settings as the panel holds them (Catalogue > Games): RTP, house edge, the
 * biggest multiplier and the per-currency bet limits. Operator users see only the games open
 * to them, with their own tightened limits applied.
 */
final class GameSettings extends Tool
{
    public function __construct(private readonly EngineRegistry $engines) {}

    public function name(): string
    {
        return 'game_settings';
    }

    public function permission(): string
    {
        return 'games.view';
    }

    protected function description(): string
    {
        return <<<'TEXT'
            The games and their current settings, read live from the panel: name, code, type (crash, dice, slot), status, RTP target and house edge (percent), and max_multiplier (the most one bet can win as a multiple of its stake; null = no fixed cap).
            Without "game": every game the user can see, one line each. With "game": that game's bet limits per currency too (min_bet, max_bet, max_win, default_bet; null = no limit).
            For an operator's staff the limits are the ones their players actually play with: the game's limits tightened by their operator's own.
            TEXT;
    }

    protected function properties(): array
    {
        return [
            'game' => ['type' => 'string', 'description' => "One game's name or code, for its limits too. Leave out to list every game."],
            'currency' => ['type' => 'string', 'description' => "With a game: only this currency's limits."],
        ];
    }

    public function run(array $input, User $user): array
    {
        $game = self::game($input);
        $currency = self::currency($input);

        if ($game === null) {
            $games = AccessControl::scopeGamesToOperator(Game::query())->orderBy('sort_order')->orderBy('name')->limit(self::maxRows())->get();

            return ['games' => $games->map(fn (Game $g): array => $this->summary($g, $user))->values()->all()];
        }

        $own = $user->operator_id === null ? null : OperatorGame::query()
            ->where('operator_id', $user->operator_id)
            ->where('game_id', $game->id)
            ->first();
        $ownLimits = $own?->limits()->get()->keyBy('currency') ?? collect();

        $limits = $game->limits()
            ->when($currency, fn ($q, string $c) => $q->where('currency', $c))
            ->orderBy('currency')
            ->get()
            ->map(function (GameLimit $limit) use ($ownLimits): array {
                /** @var OperatorGameLimit|null $mine */
                $mine = $ownLimits->get($limit->currency);
                $effective = GameLimits::combine($limit->currency, $limit, $mine);

                return [
                    'currency' => $effective->currency,
                    'min_bet' => self::amount($effective->minBet),
                    'max_bet' => self::amount($effective->maxBet),
                    'max_win' => self::amount($effective->maxWin),
                    'default_bet' => self::amount($effective->defaultBet),
                ];
            })
            ->values()
            ->all();

        return $this->summary($game, $user) + [
            'limits' => $limits,
            'limits_note' => $user->operator_id === null
                ? "The game's own limits; an operator may have tightened its own."
                : "Your players' limits: the game's, tightened by your operator's own.",
        ];
    }

    public function label(array $input): string
    {
        $game = self::text($input['game'] ?? null);

        return $game === null ? 'Game settings' : "Settings of {$game}";
    }

    /** @return array<string, mixed> */
    private function summary(Game $game, User $user): array
    {
        try {
            $max = $this->engines->forGame($game)->maxMultiplier($game);
            $max = bccomp($max, '0', 4) > 0 ? rtrim(rtrim($max, '0'), '.') : null;
        } catch (Throwable) {
            $max = null;
        }

        return array_filter([
            'name' => $game->name,
            'code' => $game->code,
            'type' => $game->type,
            'status' => $game->status,
            // Who may offer it is the platform's business.
            'access' => $user->operator_id === null ? self::enumValue($game->getAttribute('access')) : null,
            'rtp_target_percent' => round((float) $game->rtp_target * 100, 2),
            'house_edge_percent' => round((float) $game->house_edge * 100, 2),
            'max_multiplier' => $max,
        ], fn (mixed $v): bool => $v !== null);
    }
}

<?php

declare(strict_types=1);

namespace App\Support\LoadTest;

use App\Domain\Game\Limits\GameLimits;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Launch\Services\LaunchService;
use App\Domain\Launch\Services\PlaySessionService;
use App\Domain\Operator\Enums\OperatorStatus;
use App\Domain\Operator\Models\Operator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The temporary operator a bet load test plays as (loadtest:bets): its players, play sessions
 * and direct play of the chosen games, its wallet pointed at a stand-in that moves no money.
 * Everything hangs off the operator, so deleting it (cascade) removes every bet, wallet
 * transaction, session and player the test made.
 */
final class BetLoadFixture
{
    public const SLUG_PREFIX = 'loadtest-';

    /**
     * @param  list<Game>  $games  instant games (slot, dice)
     * @return array{operator: Operator, sessions: list<array{bearer: string, code: string, amount: string, params: array<string, string>}>}
     */
    public static function create(array $games, int $players, string $walletUrl): array
    {
        $operator = Operator::create([
            'name' => 'Load test (temporary, deleted after the test)',
            'slug' => self::SLUG_PREFIX.Str::lower(Str::random(8)),
            'status' => OperatorStatus::Active,
            'callback_base_url' => $walletUrl,
            'secret_key' => Str::random(64),
            'ip_whitelist' => [],
            'config' => [],
        ]);

        $sessions = [];
        foreach ($games as $game) {
            OperatorGame::create([
                'operator_id' => $operator->id,
                'game_id' => $game->id,
                'enabled' => true,
                'settings' => ['play_mode' => 'direct'],
            ]);
            $currency = self::currencyFor($game);
            $amount = app(GameLimits::class)->for($game, $operator, $currency)->minBet ?? '1.00';
            $params = $game->engineType() === 'dice' ? ['target' => '50', 'direction' => 'under'] : ['mode' => 'base'];

            // Players inner, so requests in turn go to different players.
            for ($p = 1; $p <= $players; $p++) {
                $launch = app(LaunchService::class)->issue($operator, $game, "loadtest-player-{$p}", $currency);
                [, $bearer] = app(PlaySessionService::class)->exchange($launch->token);
                $sessions[] = ['bearer' => $bearer, 'code' => (string) $game->code, 'amount' => $amount, 'params' => $params];
            }
        }

        return ['operator' => $operator, 'sessions' => $sessions];
    }

    /**
     * Deletes every load-test operator and, through the cascade, all it made.
     *
     * @return array{operators: int, bets: int, wallet_transactions: int}
     */
    public static function cleanup(): array
    {
        $ids = DB::table('operators')->where('slug', 'like', self::SLUG_PREFIX.'%')->pluck('id');
        $counts = [
            'operators' => $ids->count(),
            'bets' => DB::table('bets')->whereIn('operator_id', $ids)->count(),
            'wallet_transactions' => DB::table('wallet_transactions')->whereIn('operator_id', $ids)->count(),
        ];

        // The query builder, not models: no observers, so nothing lands in the audit log.
        DB::transaction(function () use ($ids): void {
            DB::table('wallet_transactions')->whereIn('operator_id', $ids)->delete();
            DB::table('bets')->whereIn('operator_id', $ids)->delete();
            DB::table('operators')->whereIn('id', $ids)->delete();
        });

        return $counts;
    }

    /** The game's currency to bet in: EUR when it has EUR limits, otherwise its first. */
    private static function currencyFor(Game $game): string
    {
        $currencies = GameLimit::query()->where('game_id', $game->id)->orderBy('currency')->pluck('currency')->all();

        return in_array('EUR', $currencies, true) ? 'EUR' : (string) ($currencies[0] ?? 'EUR');
    }
}

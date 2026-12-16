<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Operator\Models\Player;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One player at a glance, for support: what they staked and won (all time and the last
 * 30 days, per currency), their open bets, wins and refunds the wallet hasn't confirmed,
 * and when they last bet.
 */
final class PlayerSummary
{
    /**
     * @return array{
     *     currencies: list<array{currency: string, bets: int, stake: string, wins: string, net: string, rtp: string|null, recent_bets: int, recent_stake: string, recent_net: string}>,
     *     open_bets: int,
     *     owed: list<array{currency: string, calls: int, amount: string}>,
     *     first_bet_at: Carbon|null,
     *     last_bet_at: Carbon|null,
     * }
     */
    public function for(Player $player): array
    {
        $since = CarbonImmutable::now('UTC')->subDays(30)->format('Y-m-d H:i:s');

        $currencies = DB::table('bets')
            ->where('player_id', $player->getKey())
            ->whereIn('status', [BetStatus::Won->value, BetStatus::Lost->value])
            ->selectRaw(
                'currency, count(*) as bets, sum(amount) as stake, sum(coalesce(payout_amount, 0)) as wins, '
                .'sum(case when settled_at >= ? then 1 else 0 end) as recent_bets, '
                .'sum(case when settled_at >= ? then amount else 0 end) as recent_stake, '
                .'sum(case when settled_at >= ? then coalesce(payout_amount, 0) else 0 end) as recent_wins',
                [$since, $since, $since],
            )
            ->groupBy('currency')
            ->orderByRaw('count(*) desc')
            ->get()
            ->map(function (object $row): array {
                $stake = Money::of($row->stake);
                $wins = Money::of($row->wins);

                return [
                    'currency' => (string) $row->currency,
                    'bets' => (int) $row->bets,
                    'stake' => $stake,
                    'wins' => $wins,
                    // The player's side: positive when they are up.
                    'net' => Money::sub($wins, $stake),
                    'rtp' => Money::rtp($wins, $stake),
                    'recent_bets' => (int) $row->recent_bets,
                    'recent_stake' => Money::of($row->recent_stake),
                    'recent_net' => Money::sub(Money::of($row->recent_wins), Money::of($row->recent_stake)),
                ];
            })
            ->values()
            ->all();

        $owed = DB::table('wallet_transactions')
            ->where('player_id', $player->getKey())
            ->whereIn('type', [WalletTransactionType::Credit->value, WalletTransactionType::Rollback->value])
            ->whereIn('operator_callback_status', [WalletCallbackStatus::Pending->value, WalletCallbackStatus::Failed->value])
            ->selectRaw('currency, count(*) as calls, sum(amount) as amount')
            ->groupBy('currency')
            ->get()
            ->map(fn (object $row): array => ['currency' => (string) $row->currency, 'calls' => (int) $row->calls, 'amount' => Money::of($row->amount)])
            ->values()
            ->all();

        $span = DB::table('bets')->where('player_id', $player->getKey())
            ->selectRaw('min(placed_at) as first_bet_at, max(placed_at) as last_bet_at')
            ->first();

        return [
            'currencies' => $currencies,
            'open_bets' => DB::table('bets')->where('player_id', $player->getKey())
                ->whereIn('status', [BetStatus::Placed->value, BetStatus::Pending->value])->count(),
            'owed' => $owed,
            'first_bet_at' => $span?->first_bet_at ? Carbon::parse($span->first_bet_at)->utc() : null,
            'last_bet_at' => $span?->last_bet_at ? Carbon::parse($span->last_bet_at)->utc() : null,
        ];
    }
}

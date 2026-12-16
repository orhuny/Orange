<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The wallet ledger set against the bets, per operator and currency, over whole UTC days.
 *
 * Each bet's stake is a debit, each win a credit and each refund a rollback, sent to the
 * operator's wallet and confirmed by it. Here:
 *  - the stake and wins of the period's bets, and how much of each the wallet has not
 *    confirmed for those very bets (matched bet by bet, so nothing straddles midnight);
 *  - the ledger itself: the wallet calls made in the period that it confirmed, and what
 *    the operator kept (stakes less wins and refunds);
 *  - credits and rollbacks the wallet hasn't confirmed: money players are still owed;
 *  - those the automatic retries gave up on (wallet:reconcile), which need a person;
 *  - wins that have no credit at all, which should never happen.
 */
final readonly class WalletReconciliation
{
    /** Exception lists show at most this many rows each. */
    public const LIST_LIMIT = 50;

    /** Mocked: written by the development wallet, which confirms everything. */
    private const CONFIRMED = [WalletCallbackStatus::Completed->value, WalletCallbackStatus::Mocked->value];

    private const UNCONFIRMED = [WalletCallbackStatus::Pending->value, WalletCallbackStatus::Failed->value];

    /** Bets whose stake was taken: they count against the debits. */
    private const STAKED = [BetStatus::Placed->value, BetStatus::Won->value, BetStatus::Lost->value];

    public function __construct(
        public ReportPeriod $period,
        public ?string $currency = null,
        public ?string $operatorId = null,
    ) {}

    /**
     * One row per operator and currency that had bets or wallet calls in the period.
     *
     * @return list<array{operator_id: string, operator: string, slug: string, currency: string, bet_stake: string, stake_unconfirmed: string, bet_wins: string, wins_unconfirmed: string, debited: string, credited: string, refunded: string, net: string, unconfirmed: int, unconfirmed_amount: string, gave_up: int, failed_debits: int}>
     */
    public function rows(): array
    {
        $ledger = $this->ledger()->get()->keyBy(fn (object $r): string => $r->operator_id.'|'.$r->currency);
        $bets = $this->bets()->get()->keyBy(fn (object $r): string => $r->operator_id.'|'.$r->currency);
        $keys = $ledger->keys()->merge($bets->keys())->unique()->values();

        $operators = DB::table('operators')
            ->whereIn('id', $keys->map(fn (string $k): string => explode('|', $k)[0])->unique()->all())
            ->get(['id', 'name', 'slug'])
            ->keyBy('id');

        return $keys
            ->map(function (string $key) use ($ledger, $bets, $operators): array {
                [$operatorId, $currency] = explode('|', $key, 2);
                $l = (array) ($ledger->get($key) ?? []);
                $b = (array) ($bets->get($key) ?? []);
                $operator = $operators->get($operatorId);

                $betStake = Money::of($b['stake'] ?? null);
                $betWins = Money::of($b['wins'] ?? null);
                $debited = Money::of($l['debited'] ?? null);
                $credited = Money::of($l['credited'] ?? null);
                $refunded = Money::of($l['refunded'] ?? null);

                return [
                    'operator_id' => $operatorId,
                    'operator' => (string) ($operator->name ?? $operatorId),
                    'slug' => (string) ($operator->slug ?? ''),
                    'currency' => $currency,
                    'bet_stake' => $betStake,
                    'stake_unconfirmed' => Money::sub($betStake, Money::of($b['stake_confirmed'] ?? null)),
                    'bet_wins' => $betWins,
                    'wins_unconfirmed' => Money::sub($betWins, Money::of($b['wins_confirmed'] ?? null)),
                    'debited' => $debited,
                    'credited' => $credited,
                    'refunded' => $refunded,
                    // What the operator's wallet kept: stakes taken, less wins paid and refunds.
                    'net' => Money::sub(Money::sub($debited, $credited), $refunded),
                    'unconfirmed' => (int) ($l['unconfirmed'] ?? 0),
                    'unconfirmed_amount' => Money::of($l['unconfirmed_amount'] ?? null),
                    'gave_up' => (int) ($l['gave_up'] ?? 0),
                    'failed_debits' => (int) ($l['failed_debits'] ?? 0),
                ];
            })
            ->sortBy([['operator', 'asc'], ['currency', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Credits and rollbacks the wallet hasn't confirmed, oldest first, from any day up to
     * the end of the period: what players are still owed. Retries given up on come first.
     *
     * @return list<object>
     */
    public function unconfirmed(): array
    {
        return $this->transactions()
            ->whereIn('wallet_transactions.type', [WalletTransactionType::Credit->value, WalletTransactionType::Rollback->value])
            ->whereIn('wallet_transactions.operator_callback_status', self::UNCONFIRMED)
            ->where('wallet_transactions.created_at', '<', $this->period->end())
            ->leftJoin('players', 'players.id', '=', 'wallet_transactions.player_id')
            ->leftJoin('operators', 'operators.id', '=', 'wallet_transactions.operator_id')
            ->orderByRaw('case when wallet_transactions.reconcile_attempts >= ? then 0 else 1 end', [self::maxAttempts()])
            ->orderBy('wallet_transactions.id')
            ->limit(self::LIST_LIMIT)
            ->get([
                'wallet_transactions.id', 'wallet_transactions.bet_id', 'wallet_transactions.type', 'wallet_transactions.amount',
                'wallet_transactions.currency', 'wallet_transactions.operator_callback_status as status',
                'wallet_transactions.reconcile_attempts as attempts', 'wallet_transactions.created_at',
                'players.external_player_id as player', 'operators.slug as operator',
            ])
            ->all();
    }

    /**
     * How many unconfirmed credits and rollbacks there are in all (the list shows LIST_LIMIT),
     * or only those whose automatic retries ran out.
     */
    public function unconfirmedCount(bool $gaveUp = false): int
    {
        return $this->transactions()
            ->whereIn('wallet_transactions.type', [WalletTransactionType::Credit->value, WalletTransactionType::Rollback->value])
            ->whereIn('wallet_transactions.operator_callback_status', self::UNCONFIRMED)
            ->where('wallet_transactions.created_at', '<', $this->period->end())
            ->when($gaveUp, fn (Builder $q) => $q->where('wallet_transactions.reconcile_attempts', '>=', self::maxAttempts()))
            ->count();
    }

    /**
     * Won bets settled in the period whose win was never sent to the wallet. Should be
     * empty: a win is written in one transaction with its credit.
     *
     * @return list<object>
     */
    public function winsWithoutCredit(): array
    {
        return $this->winsWithoutCreditQuery()
            ->leftJoin('players', 'players.id', '=', 'bets.player_id')
            ->leftJoin('operators', 'operators.id', '=', 'bets.operator_id')
            ->orderBy('bets.id')
            ->limit(self::LIST_LIMIT)
            ->get(['bets.id', 'bets.amount', 'bets.payout_amount', 'bets.currency', 'bets.settled_at', 'players.external_player_id as player', 'operators.slug as operator'])
            ->all();
    }

    public function winsWithoutCreditCount(): int
    {
        return $this->winsWithoutCreditQuery()->count();
    }

    public static function maxAttempts(): int
    {
        return (int) config('wallet.reconcile.max_attempts', 12);
    }

    private function winsWithoutCreditQuery(): Builder
    {
        return DB::table('bets')
            ->where('bets.status', BetStatus::Won->value)
            ->where('bets.payout_amount', '>', 0)
            ->where('bets.settled_at', '>=', $this->period->start())
            ->where('bets.settled_at', '<', $this->period->end())
            ->when($this->currency, fn (Builder $q, string $c) => $q->where('bets.currency', $c))
            ->when($this->operatorId, fn (Builder $q, string $id) => $q->where('bets.operator_id', $id))
            ->whereNotExists(fn (Builder $q) => $q->selectRaw('1')
                ->from('wallet_transactions')
                ->whereColumn('wallet_transactions.bet_id', 'bets.id')
                ->where('wallet_transactions.type', WalletTransactionType::Credit->value));
    }

    private function transactions(): Builder
    {
        return DB::table('wallet_transactions')
            ->when($this->currency, fn (Builder $q, string $c) => $q->where('wallet_transactions.currency', $c))
            ->when($this->operatorId, fn (Builder $q, string $id) => $q->where('wallet_transactions.operator_id', $id));
    }

    /** The ledger per operator and currency: wallet calls made in the period. */
    private function ledger(): Builder
    {
        $confirmed = self::in(self::CONFIRMED);
        $unconfirmed = self::in(self::UNCONFIRMED);
        $debit = WalletTransactionType::Debit->value;
        $credit = WalletTransactionType::Credit->value;
        $rollback = WalletTransactionType::Rollback->value;
        $failed = WalletCallbackStatus::Failed->value;
        $max = self::maxAttempts();

        return $this->transactions()
            ->where('wallet_transactions.created_at', '>=', $this->period->start())
            ->where('wallet_transactions.created_at', '<', $this->period->end())
            ->selectRaw(implode(', ', [
                'wallet_transactions.operator_id',
                'wallet_transactions.currency',
                "sum(case when type = '{$debit}' and operator_callback_status in {$confirmed} then amount else 0 end) as debited",
                "sum(case when type = '{$credit}' and operator_callback_status in {$confirmed} then amount else 0 end) as credited",
                "sum(case when type = '{$rollback}' and operator_callback_status in {$confirmed} then amount else 0 end) as refunded",
                "sum(case when type in ('{$credit}', '{$rollback}') and operator_callback_status in {$unconfirmed} then 1 else 0 end) as unconfirmed",
                "sum(case when type in ('{$credit}', '{$rollback}') and operator_callback_status in {$unconfirmed} then amount else 0 end) as unconfirmed_amount",
                "sum(case when type in ('{$credit}', '{$rollback}') and operator_callback_status = '{$failed}' and reconcile_attempts >= {$max} then 1 else 0 end) as gave_up",
                "sum(case when type = '{$debit}' and operator_callback_status = '{$failed}' then 1 else 0 end) as failed_debits",
            ]))
            ->groupBy('wallet_transactions.operator_id', 'wallet_transactions.currency');
    }

    /**
     * The bets side, matched bet by bet with the wallet calls made for them: the stake of
     * bets placed in the period whose stake was taken, and how much of it the wallet
     * confirmed; the wins of bets settled in the period, and how much of them it confirmed.
     * A bet has at most one debit and one credit (their idempotency keys are unique).
     */
    private function bets(): Builder
    {
        $staked = self::in(self::STAKED);
        $won = BetStatus::Won->value;
        $placed = 'bets.placed_at >= ? and bets.placed_at < ?';
        $settled = 'bets.settled_at >= ? and bets.settled_at < ?';
        $range = [$this->period->start()->format('Y-m-d H:i:s'), $this->period->end()->format('Y-m-d H:i:s')];

        return DB::table('bets')
            ->leftJoin('wallet_transactions as debit', fn ($join) => $join->on('debit.bet_id', '=', 'bets.id')
                ->where('debit.type', WalletTransactionType::Debit->value)
                ->whereIn('debit.operator_callback_status', self::CONFIRMED))
            ->leftJoin('wallet_transactions as credit', fn ($join) => $join->on('credit.bet_id', '=', 'bets.id')
                ->where('credit.type', WalletTransactionType::Credit->value)
                ->whereIn('credit.operator_callback_status', self::CONFIRMED))
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $q) => $q->where('bets.placed_at', '>=', $this->period->start())->where('bets.placed_at', '<', $this->period->end()))
                ->orWhere(fn (Builder $q) => $q->where('bets.settled_at', '>=', $this->period->start())->where('bets.settled_at', '<', $this->period->end())))
            ->when($this->currency, fn (Builder $q, string $c) => $q->where('bets.currency', $c))
            ->when($this->operatorId, fn (Builder $q, string $id) => $q->where('bets.operator_id', $id))
            ->selectRaw(
                'bets.operator_id, bets.currency, '
                ."sum(case when bets.status in {$staked} and {$placed} then bets.amount else 0 end) as stake, "
                ."sum(case when bets.status in {$staked} and {$placed} then coalesce(debit.amount, 0) else 0 end) as stake_confirmed, "
                ."sum(case when bets.status = '{$won}' and {$settled} then coalesce(bets.payout_amount, 0) else 0 end) as wins, "
                ."sum(case when bets.status = '{$won}' and {$settled} then coalesce(credit.amount, 0) else 0 end) as wins_confirmed",
                [...$range, ...$range, ...$range, ...$range],
            )
            ->groupBy('bets.operator_id', 'bets.currency');
    }

    /** @param  list<string>  $values  enum values (code constants, never user input) */
    private static function in(array $values): string
    {
        return "('".implode("', '", $values)."')";
    }
}

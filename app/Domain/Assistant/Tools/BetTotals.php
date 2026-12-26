<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Reporting\Money;
use App\Domain\Reporting\ReportPeriod;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How many bets were placed and how each one ended (Activity > Bets, counted, never listed):
 * by status, with the stake taken, wins paid and the biggest multiplier and win.
 */
final class BetTotals extends Tool
{
    private const GROUPS = ['total', 'day', 'operator', 'game'];

    /** Bets whose stake was taken. */
    private const STAKED = [BetStatus::Placed, BetStatus::Won, BetStatus::Lost];

    public function name(): string
    {
        return 'bet_totals';
    }

    public function permission(): string
    {
        return 'bets.view';
    }

    protected function description(): string
    {
        return <<<'TEXT'
            Counts of bets placed in the period (by the UTC day they were placed), split by how they ended, the same bets as the panel's Bets page.
            Statuses: placed (still open), pending (waiting for the operator's wallet to confirm the stake), won, lost, refunded, rolled_back (cancelled after a failure), rejected (the operator's wallet refused the stake; nothing was played).
            stake_taken sums the stakes of placed, won and lost bets; wins_paid sums the payouts of won bets; max_multiplier and max_win are the biggest single values among won bets.
            Every row is for one currency. min_multiplier counts only won bets that paid at least that multiple of the stake (e.g. 100 for "100x or more").
            TEXT;
    }

    protected function properties(): array
    {
        return [
            'group_by' => ['type' => 'string', 'enum' => self::GROUPS, 'description' => 'How to split the counts. Default: total.'],
            ...self::periodProperties(),
            'currency' => self::currencyProperty(),
            'operator' => self::operatorProperty(),
            'game' => self::gameProperty(),
            'min_multiplier' => ['type' => 'number', 'description' => 'Only won bets with at least this multiplier.'],
        ];
    }

    public function run(array $input, User $user): array
    {
        $group = self::choice($input['group_by'] ?? null, self::GROUPS, 'total', 'group_by');
        $period = self::period($input);
        $operator = self::operator($input, $user);
        $game = self::game($input);
        $currency = self::currency($input);
        $min = $input['min_multiplier'] ?? null;
        if ($min !== null && (! is_numeric($min) || (float) $min <= 0)) {
            throw new ToolError('"min_multiplier" must be a number above 0.');
        }

        $query = DB::table('bets')
            ->where('bets.placed_at', '>=', $period->start())
            ->where('bets.placed_at', '<', $period->end())
            ->when($currency, fn (Builder $q, string $c) => $q->where('bets.currency', $c))
            ->when($operator, fn (Builder $q) => $q->where('bets.operator_id', $operator?->id))
            ->when($game, fn (Builder $q) => $q->where('bets.game_id', $game?->id))
            ->when($min !== null, fn (Builder $q) => $q->where('bets.status', BetStatus::Won->value)->where('bets.multiplier', '>=', (string) $min));

        [$key, $groupBy, $order] = match ($group) {
            'day' => [ReportPeriod::bucketSql('bets.placed_at', 'day').' as k', ReportPeriod::bucketSql('bets.placed_at', 'day'), 'k asc'],
            'operator' => (function () use ($query): array {
                $query->join('operators', 'operators.id', '=', 'bets.operator_id');

                return ['operators.name as k', 'operators.name', 'bets desc'];
            })(),
            'game' => (function () use ($query): array {
                $query->join('games', 'games.id', '=', 'bets.game_id');

                return ['games.name as k', 'games.name', 'bets desc'];
            })(),
            default => [null, null, null],
        };

        $won = BetStatus::Won->value;
        $staked = "'".implode("','", array_map(fn (BetStatus $s): string => $s->value, self::STAKED))."'";
        $select = ['count(*) as bets'];
        foreach (BetStatus::cases() as $status) {
            $select[] = "sum(case when bets.status = '{$status->value}' then 1 else 0 end) as s_{$status->value}";
        }
        $select[] = "sum(case when bets.status in ({$staked}) then bets.amount else 0 end) as stake_taken";
        $select[] = "sum(case when bets.status = '{$won}' then coalesce(bets.payout_amount, 0) else 0 end) as wins_paid";
        $select[] = "max(case when bets.status = '{$won}' then bets.multiplier end) as max_multiplier";
        $select[] = "max(case when bets.status = '{$won}' then bets.payout_amount end) as max_win";

        $rows = $query
            ->selectRaw(implode(', ', array_filter([$key, 'bets.currency', ...$select])))
            ->groupByRaw(implode(', ', array_filter([$groupBy, 'bets.currency'])))
            ->when($order, fn (Builder $q, string $o) => $q->orderByRaw($o))
            ->orderBy('bets.currency')
            ->limit(self::maxRows())
            ->get()
            ->map(function (object $row) use ($group): array {
                $row = (array) $row;
                $statuses = [];
                foreach (BetStatus::cases() as $status) {
                    $statuses[$status->value] = (int) $row['s_'.$status->value];
                }

                return array_filter([
                    $group => $group === 'total' ? null : (string) $row['k'],
                    'currency' => (string) $row['currency'],
                    'bets' => (int) $row['bets'],
                    'by_status' => $statuses,
                    'stake_taken' => self::amount(Money::of($row['stake_taken'])),
                    'wins_paid' => self::amount(Money::of($row['wins_paid'])),
                    'max_multiplier' => $row['max_multiplier'] === null ? null : rtrim(rtrim(number_format((float) $row['max_multiplier'], 4, '.', ''), '0'), '.'),
                    'max_win' => $row['max_win'] === null ? null : self::amount(Money::of($row['max_win'])),
                ], fn (mixed $v): bool => $v !== null);
            })
            ->values()
            ->all();

        return array_filter([
            'period' => self::periodOut($period),
            'filters' => array_filter(['currency' => $currency, 'operator' => $operator?->name, 'game' => $game?->name, 'min_multiplier' => $min]),
            'group_by' => $group,
            'rows' => $rows,
            'rows_shown' => count($rows),
            'note' => count($rows) >= self::maxRows() ? 'Only the first '.self::maxRows().' rows are shown.' : null,
        ], fn (mixed $v): bool => $v !== null);
    }

    public function label(array $input): string
    {
        $group = is_string($input['group_by'] ?? null) && in_array($input['group_by'], self::GROUPS, true) ? $input['group_by'] : 'total';
        $big = is_numeric($input['min_multiplier'] ?? null) ? ' of '.$input['min_multiplier'].'× or more' : '';

        return 'Bet counts'.$big.($group === 'total' ? '' : ' by '.$group).', '.self::periodLabel($input);
    }
}

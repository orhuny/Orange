<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Game\Enums\BetStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Stake, wins, GGR and RTP of settled bets over whole UTC days, grouped by day, month,
 * operator, game or player, and always by currency: amounts in different currencies are
 * never added up.
 *
 * A bet counts on the day it settled (won or lost). Bets that were refused, rolled back,
 * refunded or are still open took nothing and paid nothing, so they are left out; GGR is
 * stake minus wins, RTP is wins as a percentage of stake. The same rule as the dashboard.
 */
final readonly class FinancialReport
{
    /** @var array<string, string> group => label */
    public const GROUPS = [
        'day' => 'Day',
        'month' => 'Month',
        'operator' => 'Operator',
        'game' => 'Game',
        'player' => 'Player',
    ];

    /** Columns a report can be sorted by ('key' is the group itself: the day, the name…). */
    public const SORTS = ['key', 'bets', 'players', 'stake', 'wins', 'ggr', 'rtp'];

    /** Player rows on screen; the download has every one. */
    public const PLAYER_LIMIT = 500;

    private const AGGREGATES = 'count(*) as bets, count(distinct bets.player_id) as players, '
        .'sum(bets.amount) as stake, sum(coalesce(bets.payout_amount, 0)) as wins';

    private const SORT_SQL = [
        'bets' => 'count(*)',
        'players' => 'count(distinct bets.player_id)',
        'stake' => 'sum(bets.amount)',
        'wins' => 'sum(coalesce(bets.payout_amount, 0))',
        'ggr' => 'sum(bets.amount) - sum(coalesce(bets.payout_amount, 0))',
        'rtp' => 'sum(coalesce(bets.payout_amount, 0)) / nullif(sum(bets.amount), 0)',
    ];

    public string $group;

    public string $sort;

    public string $direction;

    public function __construct(
        public ReportPeriod $period,
        string $group = 'day',
        public ?string $currency = null,
        public ?string $operatorId = null,
        public ?int $gameId = null,
        ?string $sort = null,
        ?string $direction = null,
    ) {
        $this->group = array_key_exists($group, self::GROUPS) ? $group : 'day';
        $this->sort = in_array($sort, self::SORTS, true) ? $sort : self::defaultSort($this->group);
        $this->direction = in_array($direction, ['asc', 'desc'], true) ? $direction : ($this->sort === 'key' ? 'asc' : 'desc');
    }

    /** Days and months read in order; everything else biggest stake first. */
    public static function defaultSort(string $group): string
    {
        return in_array($group, ['day', 'month'], true) ? 'key' : 'stake';
    }

    /**
     * One row per group and currency.
     *
     * @return list<array{key: string, label: string, detail: string|null, currency: string, bets: int, players: int, stake: string, wins: string, ggr: string, rtp: string|null, target: string|null, delta: string|null}>
     */
    public function rows(?int $limit = null): array
    {
        return $this->grouped()
            ->when($limit, fn (Builder $q, int $limit) => $q->limit($limit))
            ->get()
            ->map(fn (object $row): array => $this->row((array) $row))
            ->values()
            ->all();
    }

    /**
     * Every row, for the download: streamed, so a player report of any size fits.
     *
     * @return iterable<array{key: string, label: string, detail: string|null, currency: string, bets: int, players: int, stake: string, wins: string, ggr: string, rtp: string|null, target: string|null, delta: string|null}>
     */
    public function cursor(): iterable
    {
        foreach ($this->grouped()->cursor() as $row) {
            yield $this->row((array) $row);
        }
    }

    /** How many rows the report has (the screen shows at most PLAYER_LIMIT players). */
    public function count(): int
    {
        return DB::query()->fromSub($this->grouped()->reorder(), 'report_rows')->count();
    }

    /**
     * The whole period per currency. Players are counted once each, however many rows they
     * appear in.
     *
     * @return list<array{currency: string, bets: int, players: int, stake: string, wins: string, ggr: string, rtp: string|null}>
     */
    public function totals(): array
    {
        return $this->base()
            ->selectRaw('bets.currency, '.self::AGGREGATES)
            ->groupBy('bets.currency')
            ->orderBy('bets.currency')
            ->get()
            ->map(function (object $row): array {
                $row = (array) $row;
                $stake = Money::of($row['stake']);
                $wins = Money::of($row['wins']);

                return [
                    'currency' => (string) $row['currency'],
                    'bets' => (int) $row['bets'],
                    'players' => (int) $row['players'],
                    'stake' => $stake,
                    'wins' => $wins,
                    'ggr' => Money::sub($stake, $wins),
                    'rtp' => Money::rtp($wins, $stake),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The download: the rows, then the totals per currency.
     *
     * @return iterable<list<string|int|null>>
     */
    public function csv(): iterable
    {
        $game = $this->group === 'game';
        $player = $this->group === 'player';
        $first = match ($this->group) {
            'day' => ['Day (UTC)'],
            'month' => ['Month (UTC)'],
            'operator' => ['Operator', 'Operator slug'],
            'game' => ['Game', 'Game code'],
            default => ['Player', 'Operator'],
        };

        yield [...$first, 'Currency', 'Bets', ...($player ? [] : ['Players']), 'Stake', 'Wins', 'GGR', 'RTP %', ...($game ? ['Target RTP %', 'RTP − target (points)'] : [])];

        foreach ($this->cursor() as $row) {
            yield [
                $row['label'],
                ...(count($first) === 2 ? [$row['detail']] : []),
                $row['currency'],
                $row['bets'],
                ...($player ? [] : [$row['players']]),
                Money::plain($row['stake']),
                Money::plain($row['wins']),
                Money::plain($row['ggr']),
                $row['rtp'],
                ...($game ? [$row['target'], $row['delta']] : []),
            ];
        }

        foreach ($this->totals() as $total) {
            yield [
                'Total',
                ...(count($first) === 2 ? [''] : []),
                $total['currency'],
                $total['bets'],
                ...($player ? [] : [$total['players']]),
                Money::plain($total['stake']),
                Money::plain($total['wins']),
                Money::plain($total['ggr']),
                $total['rtp'],
                ...($game ? ['', ''] : []),
            ];
        }
    }

    /** Settled bets in the period, narrowed by the filters. */
    private function base(): Builder
    {
        return DB::table('bets')
            ->whereIn('bets.status', [BetStatus::Won->value, BetStatus::Lost->value])
            ->where('bets.settled_at', '>=', $this->period->start())
            ->where('bets.settled_at', '<', $this->period->end())
            ->when($this->currency, fn (Builder $q, string $currency) => $q->where('bets.currency', $currency))
            ->when($this->operatorId, fn (Builder $q, string $id) => $q->where('bets.operator_id', $id))
            ->when($this->gameId, fn (Builder $q, int $id) => $q->where('bets.game_id', $id));
    }

    private function grouped(): Builder
    {
        $query = $this->base();

        // [what the row is (k, label, detail…), what it is grouped by, how "sort by name" sorts]
        [$select, $groupBy, $keySort] = match ($this->group) {
            'operator' => (function () use ($query): array {
                $query->join('operators', 'operators.id', '=', 'bets.operator_id');

                return ['bets.operator_id as k, operators.name as label, operators.slug as detail',
                    'bets.operator_id, operators.name, operators.slug', 'operators.name'];
            })(),
            'game' => (function () use ($query): array {
                $query->join('games', 'games.id', '=', 'bets.game_id');

                return ['bets.game_id as k, games.name as label, games.code as detail, games.rtp_target as target',
                    'bets.game_id, games.name, games.code, games.rtp_target', 'games.name'];
            })(),
            'player' => (function () use ($query): array {
                $query->join('players', 'players.id', '=', 'bets.player_id')
                    ->join('operators', 'operators.id', '=', 'bets.operator_id');

                return ['bets.player_id as k, players.external_player_id as label, operators.slug as detail',
                    'bets.player_id, players.external_player_id, operators.slug', 'players.external_player_id'];
            })(),
            default => (function (): array {
                $bucket = ReportPeriod::bucketSql('bets.settled_at', $this->group);

                return ["{$bucket} as k", $bucket, $bucket];
            })(),
        };

        $sortSql = $this->sort === 'key' ? $keySort : self::SORT_SQL[$this->sort];

        return $query
            ->selectRaw("{$select}, bets.currency, ".self::AGGREGATES)
            ->groupByRaw("{$groupBy}, bets.currency")
            ->orderByRaw("{$sortSql} {$this->direction}")
            ->orderBy('bets.currency')
            ->orderByRaw($keySort);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{key: string, label: string, detail: string|null, currency: string, bets: int, players: int, stake: string, wins: string, ggr: string, rtp: string|null, target: string|null, delta: string|null}
     */
    private function row(array $row): array
    {
        $stake = Money::of($row['stake']);
        $wins = Money::of($row['wins']);
        $rtp = Money::rtp($wins, $stake);
        $target = isset($row['target']) && is_numeric($row['target'])
            ? Money::round(bcmul(Money::of($row['target']), '100', 8), 2)
            : null;

        return [
            'key' => (string) $row['k'],
            'label' => (string) ($row['label'] ?? $row['k']),
            'detail' => isset($row['detail']) ? (string) $row['detail'] : null,
            'currency' => (string) $row['currency'],
            'bets' => (int) $row['bets'],
            'players' => (int) $row['players'],
            'stake' => $stake,
            'wins' => $wins,
            'ggr' => Money::sub($stake, $wins),
            'rtp' => $rtp,
            'target' => $target,
            'delta' => $rtp !== null && $target !== null ? bcsub($rtp, $target, 2) : null,
        ];
    }
}

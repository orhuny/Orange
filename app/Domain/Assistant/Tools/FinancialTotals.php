<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Reporting\FinancialReport;
use App\Models\User;

/**
 * The financial report's figures (Reports > Financial report): stake, wins, GGR and RTP of
 * settled bets. Never by player: only the period's totals, or by day, month, operator or game.
 */
final class FinancialTotals extends Tool
{
    private const GROUPS = ['total', 'day', 'month', 'operator', 'game'];

    public function name(): string
    {
        return 'financial_totals';
    }

    public function permission(): string
    {
        return 'reports.view';
    }

    protected function description(): string
    {
        return <<<'TEXT'
            Stake, wins, GGR and RTP of settled bets, the same figures as the panel's Financial report.
            A bet counts on the UTC day it settled (won or lost); open, refused, rolled-back and refunded bets took and paid nothing and are left out.
            GGR = stake - wins. RTP = wins as a percentage of stake (actual, measured). For games, target_rtp is the RTP the game is set to and delta_points is actual minus target.
            Amounts in different currencies are never added together: every row and total is for one currency.
            "players" counts distinct players. Rows are sorted biggest first by sort_by (days and months in date order by default).
            group_by: total (the period's totals only), day, month, operator or game.
            TEXT;
    }

    protected function properties(): array
    {
        return [
            'group_by' => ['type' => 'string', 'enum' => self::GROUPS, 'description' => 'How to split the figures. Default: total.'],
            ...self::periodProperties(),
            'currency' => self::currencyProperty(),
            'operator' => self::operatorProperty(),
            'game' => self::gameProperty(),
            'sort_by' => ['type' => 'string', 'enum' => FinancialReport::SORTS, 'description' => 'Sort rows by this column ("key" = date or name). Default: date order for day and month, else stake.'],
        ];
    }

    public function run(array $input, User $user): array
    {
        $group = self::choice($input['group_by'] ?? null, self::GROUPS, 'total', 'group_by');
        $period = self::period($input);
        $operator = self::operator($input, $user);
        $game = self::game($input);
        $currency = self::currency($input);
        $sort = isset($input['sort_by']) ? self::choice($input['sort_by'], FinancialReport::SORTS, 'key', 'sort_by') : null;

        $report = new FinancialReport($period, $group === 'total' ? 'day' : $group, $currency, $operator?->id, $game?->id, $sort);

        $out = [
            'period' => self::periodOut($period),
            'filters' => array_filter(['currency' => $currency, 'operator' => $operator?->name, 'game' => $game?->name]),
            'totals' => array_map(fn (array $t): array => [
                'currency' => $t['currency'],
                'bets' => $t['bets'],
                'players' => $t['players'],
                'stake' => self::amount($t['stake']),
                'wins' => self::amount($t['wins']),
                'ggr' => self::amount($t['ggr']),
                'rtp_percent' => $t['rtp'],
            ], $report->totals()),
        ];

        if ($group === 'total') {
            return $out;
        }

        $rows = $report->rows(self::maxRows());
        $count = count($rows) < self::maxRows() ? count($rows) : $report->count();

        return $out + [
            'group_by' => $group,
            'rows' => array_map(fn (array $r): array => array_filter([
                $group => $r['label'],
                'code' => $group === 'game' ? $r['detail'] : null,
                'currency' => $r['currency'],
                'bets' => $r['bets'],
                'players' => $r['players'],
                'stake' => self::amount($r['stake']),
                'wins' => self::amount($r['wins']),
                'ggr' => self::amount($r['ggr']),
                'rtp_percent' => $r['rtp'],
                'target_rtp_percent' => $r['target'],
                'delta_points' => $r['delta'],
            ], fn (mixed $v): bool => $v !== null), $rows),
            'rows_shown' => count($rows),
            'rows_in_all' => $count,
        ];
    }

    public function label(array $input): string
    {
        $group = is_string($input['group_by'] ?? null) && in_array($input['group_by'], self::GROUPS, true) ? $input['group_by'] : 'total';
        $by = $group === 'total' ? 'totals' : 'by '.$group;

        return "Financial {$by}, ".self::periodLabel($input);
    }
}

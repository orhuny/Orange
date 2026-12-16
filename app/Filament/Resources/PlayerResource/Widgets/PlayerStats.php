<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlayerResource\Widgets;

use App\Domain\Operator\Models\Player;
use App\Domain\Reporting\Money;
use App\Domain\Reporting\PlayerSummary;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/** The player at a glance on their page: money per currency, open bets, what the wallet owes them. */
class PlayerStats extends StatsOverviewWidget
{
    public ?Model $record = null;

    /** Rendered with the page: support reads it first, and it is a handful of small queries. */
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        if (! $this->record instanceof Player) {
            return [];
        }

        $summary = app(PlayerSummary::class)->for($this->record);
        $stats = [];

        foreach ($summary['currencies'] as $c) {
            $cur = $c['currency'];
            $stats[] = Stat::make("Staked ({$cur})", Money::display($c['stake']))
                ->description(number_format($c['bets']).' settled bets · '.Money::display($c['recent_stake']).' in the last 30 days')
                ->icon('heroicon-o-ticket');
            $stats[] = Stat::make("Won ({$cur})", Money::display($c['wins']))
                ->description($c['rtp'] === null ? 'no stake yet' : $c['rtp'].'% of stake returned')
                ->icon('heroicon-o-trophy');
            $stats[] = Stat::make("Player's net ({$cur})", (bccomp($c['net'], '0', 8) > 0 ? '+' : '').Money::display($c['net']))
                ->description('last 30 days: '.(bccomp($c['recent_net'], '0', 8) > 0 ? '+' : '').Money::display($c['recent_net']))
                ->icon('heroicon-o-scale')
                ->color(bccomp($c['net'], '0', 8) > 0 ? 'warning' : 'gray');
        }

        $owed = collect($summary['owed']);
        $stats[] = Stat::make('Awaiting the wallet', $owed->isEmpty() ? 'Nothing' : $owed->map(fn (array $o): string => Money::display($o['amount']).' '.$o['currency'])->implode(' · '))
            ->description($owed->isEmpty() ? 'every win and refund confirmed' : ($owed->sum('calls') === 1 ? '1 win or refund' : $owed->sum('calls').' wins or refunds').' not yet confirmed by the wallet')
            ->icon($owed->isEmpty() ? 'heroicon-o-check-circle' : 'heroicon-o-clock')
            ->color($owed->isEmpty() ? 'success' : 'danger');
        $stats[] = Stat::make('Open bets', number_format($summary['open_bets']))
            ->description('placed, not settled yet')
            ->icon('heroicon-o-arrow-path');
        $stats[] = Stat::make('Last bet (UTC)', $summary['last_bet_at'] ? $summary['last_bet_at']->format('j M, H:i') : 'Never')
            ->description($summary['first_bet_at'] ? $summary['last_bet_at']?->format('Y').' · first bet '.$summary['first_bet_at']->format('j M Y') : 'no bets yet')
            ->icon('heroicon-o-clock');

        return $stats;
    }
}

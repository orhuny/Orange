<?php

declare(strict_types=1);

namespace App\Filament\Resources\BetResource\Pages;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Cashout;
use App\Domain\Game\Services\BetReplay;
use App\Filament\Resources\BetResource;
use App\Support\PlayerLanguage;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * One bet: its result and money at a glance, its replay (the game itself playing the stored
 * result back, BetReplayController in a frame), its fairness check, its wallet calls and the
 * round in words. ?autoplay=1 (the list's Replay action) starts the replay at once.
 */
class ViewBet extends ViewRecord
{
    protected static string $resource = BetResource::class;

    protected string $view = 'filament.bets.view-bet';

    public bool $autoplay = false;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->autoplay = request()->boolean('autoplay');
    }

    public function getTitle(): string
    {
        return 'Bet #'.$this->bet()->getKey();
    }

    public function getSubheading(): string
    {
        $bet = $this->bet();

        return trim(($bet->game?->name ?? 'Unknown game').' · '.($bet->placed_at?->utc()->format('j M Y, H:i:s').' UTC'), ' ·');
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openReplay')
                ->label('Open replay in a new tab')
                ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                ->color('gray')
                ->url(fn (): string => $this->replayUrl(autoplay: true))
                ->openUrlInNewTab()
                ->visible(fn (): bool => app(BetReplay::class)->replayable($this->bet())),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $bet = $this->bet();
        $replay = app(BetReplay::class);
        $replayable = $replay->replayable($bet);
        // A crash bet's cash-out (bets of other games have none).
        $cashout = $bet->getRelationValue('cashout');
        $cashout = $cashout instanceof Cashout ? $cashout : null;
        $payout = (string) ($bet->payout_amount ?? $cashout?->payout_amount ?? '0');
        $status = $bet->getAttribute('status');
        $settled = in_array($status, [BetStatus::Won, BetStatus::Lost], true);
        $params = (array) $bet->getAttribute('params');

        return [
            'bet' => $bet,
            'game' => $bet->game,
            'thumbnail' => $bet->game ? $replay->thumbnail($bet->game) : null,
            'status' => $status,
            'mode' => $this->modeLabel($bet->game?->type, (string) ($params['mode'] ?? '')),
            'stats' => [
                'stake' => bcadd((string) $bet->amount, '0', 2),
                'win' => bcadd($payout, '0', 2),
                'multiplier' => $settled ? number_format((float) ($bet->multiplier ?? $cashout?->multiplier ?? 0), 2).'×' : '—',
                'net' => $settled ? bcsub($payout, (string) $bet->amount, 2) : null,
            ],
            'replayable' => $replayable,
            'replayUrl' => $replayable ? $this->replayUrl(autoplay: true) : null,
            // The replay starts in the language the player played in; the page switches it.
            'replayLanguage' => $replay->language($bet),
            'languages' => PlayerLanguage::supported(),
            'payload' => $replayable ? $replay->payload($bet) : null,
            'verify' => $replay->verify($bet),
            'roundRecord' => $replay->record($bet),
            'wallet' => $replay->wallet($bet),
            'raw' => json_encode(['params' => $params, 'outcome' => $bet->getAttribute('outcome')], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }

    /** Whole relations, once a request: the resource's query loads only a few columns of each, for the list. */
    private bool $full = false;

    private function bet(): Bet
    {
        /** @var Bet $bet */
        $bet = $this->getRecord();
        if (! $this->full) {
            $bet->load(['game', 'player', 'operator', 'playerSeed', 'round', 'cashout']);
            $this->full = true;
        }

        return $bet;
    }

    private function replayUrl(bool $autoplay = false): string
    {
        return route('filament.admin.replay.bet', ['bet' => $this->bet()->getKey()] + ($autoplay ? ['autoplay' => 1] : []));
    }

    private function modeLabel(?string $type, string $mode): ?string
    {
        return match (true) {
            $type !== 'slot' => null,
            $mode === 'ante' => 'Ante bet',
            $mode === 'buy' => 'Bought free spins',
            $mode === 'super' => 'Super buy',
            default => 'Base game',
        };
    }
}

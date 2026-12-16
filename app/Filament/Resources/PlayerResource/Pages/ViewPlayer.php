<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlayerResource\Pages;

use App\Domain\Operator\Models\Player;
use App\Filament\Resources\PlayerResource;
use App\Filament\Resources\PlayerResource\Widgets\PlayerStats;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\Width;

/**
 * One player, for support: who they are, their money at a glance, and below it their
 * bets, wallet calls and play sessions.
 */
class ViewPlayer extends ViewRecord
{
    protected static string $resource = PlayerResource::class;

    public function getTitle(): string
    {
        $player = $this->getRecord();

        return 'Player '.($player instanceof Player ? $player->external_player_id : '');
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }

    protected function getHeaderWidgets(): array
    {
        return [PlayerStats::class];
    }
}

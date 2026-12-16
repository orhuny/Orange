<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlayerResource\RelationManagers;

use App\Domain\Launch\Models\PlaySession;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** When and where the player played: each launch of a game or the lobby. */
class PlaySessionsRelationManager extends RelationManager
{
    protected static string $relationship = 'playSessions';

    protected static ?string $title = 'Sessions';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('players.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('game:id,name'))
            ->columns([
                TextColumn::make('created_at')->label('Started (UTC)')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('game.name')->label('Game')
                    ->state(fn (PlaySession $record): string => $record->getAttribute('lobby') ? 'Lobby' : ($record->game->name ?? '—')),
                TextColumn::make('currency'),
                TextColumn::make('language')->placeholder('—'),
                TextColumn::make('last_seen_at')->label('Last seen (UTC)')->dateTime('Y-m-d H:i:s')->placeholder('—')->sortable(),
                TextColumn::make('expires_at')->label('Expires (UTC)')->dateTime('Y-m-d H:i:s'),
                IconColumn::make('active')
                    ->label('Open')
                    ->state(fn (PlaySession $record): bool => $record->isUsable())
                    ->boolean(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}

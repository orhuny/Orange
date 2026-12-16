<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlayerResource\RelationManagers;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Filament\Filters\DateRangeFilter;
use App\Filament\Resources\BetResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The player's bets, newest first; a row opens the bet (replay, fairness, money). */
class BetsRelationManager extends RelationManager
{
    protected static string $relationship = 'bets';

    protected static ?string $title = 'Bets';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('bets.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['game:id,code,name', 'cashout']))
            ->columns([
                TextColumn::make('id')->label('Bet')->sortable(),
                TextColumn::make('game.name')->label('Game'),
                TextColumn::make('amount')->label('Stake')->numeric(decimalPlaces: 2),
                TextColumn::make('currency'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (BetStatus $state): string => match ($state) {
                        BetStatus::Won => 'success',
                        BetStatus::Lost => 'danger',
                        BetStatus::Placed, BetStatus::Pending, BetStatus::Refunded => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('multiplier')
                    ->state(fn (Bet $record): ?string => $record->multiplier !== null ? (string) $record->multiplier : $record->cashout?->multiplier)
                    ->numeric(decimalPlaces: 2)->suffix('x')->placeholder('—'),
                TextColumn::make('payout_amount')
                    ->label('Win')
                    ->state(fn (Bet $record): ?string => $record->payout_amount !== null ? (string) $record->payout_amount : $record->cashout?->payout_amount)
                    ->numeric(decimalPlaces: 2)->placeholder('—'),
                TextColumn::make('placed_at')->label('Placed (UTC)')->dateTime('Y-m-d H:i:s')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(BetStatus::cases())->mapWithKeys(fn (BetStatus $s): array => [$s->value => ucfirst(str_replace('_', ' ', $s->value))])),
                DateRangeFilter::make('placed_at', 'Placed'),
            ])
            ->recordUrl(fn (Bet $record): string => BetResource::getUrl('view', ['record' => $record]))
            ->defaultSort('id', 'desc');
    }
}

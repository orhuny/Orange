<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Operator\Models\Player;
use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Filters\DateRangeFilter;
use App\Filament\Resources\PlayerResource\Pages;
use App\Filament\Resources\PlayerResource\RelationManagers;
use App\Support\AccessControl;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PlayerResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static string $permission = 'players';

    protected static ?string $model = Player::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Operators';

    protected static ?int $navigationSort = 20;

    public static function getEloquentQuery(): Builder
    {
        return AccessControl::scopeToOperator(parent::getEloquentQuery())->with('operator:id,name,slug');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->columns(['md' => 4])
                ->schema([
                    TextEntry::make('external_player_id')->label('Player id (operator)')->copyable()->fontFamily('mono'),
                    TextEntry::make('username')->placeholder('—'),
                    TextEntry::make('operator.name')->label('Operator')
                        ->visible(fn (): bool => AccessControl::operatorId() === null),
                    TextEntry::make('currency'),
                    TextEntry::make('country')->placeholder('—'),
                    TextEntry::make('status')->badge()->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'),
                    TextEntry::make('risk_score')->label('Risk score'),
                    TextEntry::make('created_at')->label('First seen (UTC)')->dateTime('j M Y, H:i'),
                    TextEntry::make('id')->label('Orange player id')->copyable()->fontFamily('mono')->color('gray'),
                ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\BetsRelationManager::class,
            RelationManagers\WalletTransactionsRelationManager::class,
            RelationManagers\PlaySessionsRelationManager::class,
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('external_player_id')->searchable()->copyable(),
                TextColumn::make('username')->searchable()->placeholder('—'),
                TextColumn::make('operator.slug')->searchable(),
                TextColumn::make('currency'),
                TextColumn::make('country')->placeholder('—'),
                TextColumn::make('status')->badge()->color(fn (string $state): string => $state === 'active' ? 'success' : 'danger'),
                TextColumn::make('risk_score')->numeric()->placeholder('0'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                DateRangeFilter::make('created_at', 'Registered'),
            ])
            // A row opens the player: their money at a glance, bets, wallet calls and sessions.
            ->recordUrl(fn (Player $record): string => static::getUrl('view', ['record' => $record]))
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->persistFiltersInSession();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlayers::route('/'),
            'view' => Pages\ViewPlayer::route('/{record}'),
        ];
    }
}

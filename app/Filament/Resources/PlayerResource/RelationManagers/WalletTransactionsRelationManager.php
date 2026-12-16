<?php

declare(strict_types=1);

namespace App\Filament\Resources\PlayerResource\RelationManagers;

use App\Domain\Reporting\WalletReconciliation;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Resources\BetResource;
use App\Filament\Resources\WalletTransactionResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** The player's wallet calls: where "I never got my win" is answered. */
class WalletTransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'walletTransactions';

    protected static ?string $title = 'Wallet calls';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('wallet.view');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('Tx')->sortable()->fontFamily('mono'),
                TextColumn::make('created_at')->label('Sent (UTC)')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (WalletTransactionType $state): string => match ($state) {
                        WalletTransactionType::Debit => 'Stake',
                        WalletTransactionType::Credit => 'Win',
                        WalletTransactionType::Rollback => 'Refund',
                    })
                    ->color(fn (WalletTransactionType $state): string => match ($state) {
                        WalletTransactionType::Debit => 'gray',
                        WalletTransactionType::Credit => 'success',
                        WalletTransactionType::Rollback => 'warning',
                    }),
                TextColumn::make('amount')->numeric(decimalPlaces: 2),
                TextColumn::make('currency'),
                TextColumn::make('operator_callback_status')
                    ->label('Wallet')
                    ->badge()
                    ->formatStateUsing(fn (WalletCallbackStatus $state): string => match ($state) {
                        WalletCallbackStatus::Completed => 'Confirmed',
                        WalletCallbackStatus::Mocked => 'Confirmed (dev)',
                        WalletCallbackStatus::Pending => 'Awaiting',
                        WalletCallbackStatus::Failed => 'Failed',
                    })
                    ->color(fn (WalletCallbackStatus $state): string => match ($state) {
                        WalletCallbackStatus::Completed, WalletCallbackStatus::Mocked => 'success',
                        WalletCallbackStatus::Pending => 'warning',
                        WalletCallbackStatus::Failed => 'danger',
                    }),
                TextColumn::make('reconcile_attempts')->label('Retries')
                    ->color(fn (int $state): ?string => $state >= WalletReconciliation::maxAttempts() ? 'danger' : null),
                TextColumn::make('bet_id')->label('Bet')->placeholder('—'),
                TextColumn::make('idempotency_key')->label('Idempotency key')->fontFamily('mono')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('type')->options([
                    WalletTransactionType::Debit->value => 'Stake',
                    WalletTransactionType::Credit->value => 'Win',
                    WalletTransactionType::Rollback->value => 'Refund',
                ]),
                Filter::make('owed')
                    ->label('Not yet confirmed wins and refunds')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => WalletTransactionResource::unconfirmed($query)),
            ])
            ->recordUrl(fn (WalletTransaction $record): ?string => $record->bet_id !== null && auth()->user()?->can('bets.view')
                ? BetResource::getUrl('view', ['record' => $record->bet_id]) : null)
            ->defaultSort('id', 'desc');
    }
}

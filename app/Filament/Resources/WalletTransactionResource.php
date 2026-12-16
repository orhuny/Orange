<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Reporting\WalletReconciliation;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Exports\WalletTransactionExporter;
use App\Filament\Filters\DateRangeFilter;
use App\Filament\Reports\ReportPage;
use App\Filament\Resources\WalletTransactionResource\Pages;
use App\Support\AccessControl;
use BackedEnum;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * The wallet ledger: every stake debit, win credit and refund (rollback) sent to an
 * operator's wallet, with the wallet's answer. Read-only. Support finds a player's
 * missing win here; finance exports it to settle with the operator.
 */
class WalletTransactionResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static string $permission = 'wallet';

    protected static ?string $model = WalletTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|\UnitEnum|null $navigationGroup = 'Activity';

    protected static ?string $navigationLabel = 'Wallet ledger';

    protected static ?string $breadcrumb = 'Wallet ledger';

    protected static ?string $modelLabel = 'wallet transaction';

    protected static ?string $slug = 'wallet-transactions';

    protected static ?int $navigationSort = 40;

    public static function getEloquentQuery(): Builder
    {
        return AccessControl::scopeToOperator(parent::getEloquentQuery())
            ->with(['operator:id,slug', 'player:id,external_player_id']);
    }

    /** Wins and refunds whose automatic retries ran out: someone must settle them by hand. */
    public static function getNavigationBadge(): ?string
    {
        $count = Cache::remember(
            'admin.nav.wallet-gave-up:'.(AccessControl::operatorId() ?? 'all'),
            30,
            fn (): int => self::gaveUp(AccessControl::scopeToOperator(WalletTransaction::query()))->count(),
        );

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Wins or refunds the wallet never confirmed, after every automatic retry';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('Tx')->sortable()->fontFamily('mono'),
                TextColumn::make('created_at')->label('Sent (UTC)')->dateTime('Y-m-d H:i:s')->sortable(),
                TextColumn::make('operator.slug')->label('Operator')->visible(fn (): bool => AccessControl::operatorId() === null),
                TextColumn::make('player.external_player_id')->label('Player')->searchable(),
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
                TextColumn::make('reconcile_attempts')
                    ->label('Retries')
                    ->numeric()
                    ->color(fn (int $state): ?string => $state >= WalletReconciliation::maxAttempts() ? 'danger' : null)
                    ->toggleable(),
                TextColumn::make('bet_id')
                    ->label('Bet')
                    ->placeholder('—')
                    ->url(fn (WalletTransaction $record): ?string => $record->bet_id !== null && auth()->user()?->can('bets.view')
                        ? BetResource::getUrl('view', ['record' => $record->bet_id]) : null)
                    ->color('primary'),
                TextColumn::make('answered_at')->label('Answered (UTC)')->dateTime('Y-m-d H:i:s')->placeholder('—')->toggleable(),
                TextColumn::make('idempotency_key')->label('Idempotency key')->fontFamily('mono')->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('reference')
                    ->schema([
                        TextInput::make('reference')
                            ->label('Tx id, bet id or idempotency key')
                            ->placeholder('e.g. 1234 or payout:5678'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::reference($query, $data['reference'] ?? null))
                    ->indicateUsing(fn (array $data): ?string => filled($data['reference'] ?? null) ? 'Reference: '.$data['reference'] : null),
                SelectFilter::make('type')
                    ->options([
                        WalletTransactionType::Debit->value => 'Stake (debit)',
                        WalletTransactionType::Credit->value => 'Win (credit)',
                        WalletTransactionType::Rollback->value => 'Refund (rollback)',
                    ]),
                SelectFilter::make('operator_callback_status')
                    ->label('Wallet status')
                    ->options([
                        WalletCallbackStatus::Completed->value => 'Confirmed',
                        WalletCallbackStatus::Pending->value => 'Awaiting',
                        WalletCallbackStatus::Failed->value => 'Failed',
                        WalletCallbackStatus::Mocked->value => 'Confirmed (dev)',
                    ]),
                Filter::make('owed')
                    ->label('Wins and refunds not yet confirmed')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => self::unconfirmed($query)),
                Filter::make('gave_up')
                    ->label('Retries given up')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => self::gaveUp($query)),
                SelectFilter::make('operator')
                    ->relationship('operator', 'slug')
                    ->visible(fn (): bool => AccessControl::operatorId() === null)
                    ->searchable()
                    ->preload(),
                SelectFilter::make('currency')
                    ->options(fn (): array => ReportPage::currencies()),
                DateRangeFilter::make('created_at', 'Sent'),
            ])
            ->headerActions([
                ExportAction::make()
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('wallet.export'))
                    ->exporter(WalletTransactionExporter::class)
                    ->label('Export')
                    ->icon('heroicon-o-arrow-down-tray'),
            ])
            ->recordUrl(fn (WalletTransaction $record): ?string => $record->bet_id !== null && auth()->user()?->can('bets.view')
                ? BetResource::getUrl('view', ['record' => $record->bet_id]) : null)
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->persistFiltersInSession();
    }

    /**
     * Credits and rollbacks the wallet hasn't confirmed: money players are still owed.
     *
     * @param  Builder<WalletTransaction>  $query
     * @return Builder<WalletTransaction>
     */
    public static function unconfirmed(Builder $query): Builder
    {
        return $query
            ->whereIn('type', [WalletTransactionType::Credit->value, WalletTransactionType::Rollback->value])
            ->whereIn('operator_callback_status', [WalletCallbackStatus::Pending->value, WalletCallbackStatus::Failed->value]);
    }

    /**
     * @param  Builder<WalletTransaction>  $query
     * @return Builder<WalletTransaction>
     */
    public static function gaveUp(Builder $query): Builder
    {
        return self::unconfirmed($query)->where('reconcile_attempts', '>=', WalletReconciliation::maxAttempts());
    }

    /**
     * What an operator's support quotes: the tx_id or idempotency key of a wallet call, or
     * the bet id. Exact matches only.
     *
     * @param  Builder<WalletTransaction>  $query
     * @return Builder<WalletTransaction>
     */
    private static function reference(Builder $query, mixed $reference): Builder
    {
        $reference = is_string($reference) ? trim($reference) : '';
        if ($reference === '') {
            return $query;
        }

        return $query->where(fn (Builder $q) => ctype_digit($reference) && strlen($reference) < 19
            ? $q->whereKey((int) $reference)->orWhere('bet_id', (int) $reference)->orWhere('idempotency_key', $reference)
            : $q->where('idempotency_key', $reference));
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWalletTransactions::route('/'),
        ];
    }
}

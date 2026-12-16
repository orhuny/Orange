<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Services\BetReplay;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Concerns\AuthorizesWithPermissions;
use App\Filament\Exports\BetExporter;
use App\Filament\Filters\DateRangeFilter;
use App\Filament\Reports\ReportPage;
use App\Filament\Resources\BetResource\Pages;
use App\Support\AccessControl;
use BackedEnum;
use Filament\Actions\Action;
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
use Illuminate\Support\Str;

class BetResource extends Resource
{
    use AuthorizesWithPermissions;

    protected static string $permission = 'bets';

    protected static ?string $model = Bet::class;

    /**
     * Eager-load every relation the list table touches so the listing is a
     * single SELECT + one IN-query per relation instead of an N+1 storm.
     * The `net` column uses a state closure that reads $record->cashout,
     * which Filament cannot auto-detect, so we declare it explicitly here.
     */
    public static function getEloquentQuery(): Builder
    {
        return AccessControl::scopeToOperator(parent::getEloquentQuery())
            // type, state and crash_point: what the Replay action needs to know a bet can be played back.
            ->with(['game:id,code,type', 'round:id,round_uuid,state,crash_point', 'operator:id,slug', 'player:id,external_player_id', 'cashout']);
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|\UnitEnum|null $navigationGroup = 'Activity';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('game.code')->label('Game')->badge()->color('gray'),
                TextColumn::make('round.round_uuid')->limit(8)->fontFamily('mono')->label('Round')->placeholder('—'),
                TextColumn::make('operator.slug')->searchable(),
                TextColumn::make('player.external_player_id')->label('Player')->searchable(),
                TextColumn::make('amount')->numeric(decimalPlaces: 2),
                TextColumn::make('currency'),
                TextColumn::make('auto_cashout_at')->numeric(decimalPlaces: 2)->suffix('x')->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        BetStatus::Placed => 'info',
                        BetStatus::Won => 'success',
                        BetStatus::Lost => 'danger',
                        BetStatus::Refunded => 'warning',
                        BetStatus::RolledBack => 'gray',
                        BetStatus::Pending => 'warning',
                        BetStatus::Rejected => 'gray',
                        default => 'gray',
                    }),
                // Settlement as recorded on the bet (every game); crash bets settled before
                // the multi-game schema fall back to their cashout.
                TextColumn::make('multiplier')
                    ->label('Multiplier')
                    ->state(fn (Bet $record): ?string => $record->multiplier !== null ? (string) $record->multiplier : $record->cashout?->multiplier)
                    ->numeric(decimalPlaces: 2)
                    ->suffix('x')
                    ->placeholder('—'),
                TextColumn::make('payout_amount')
                    ->label('Payout')
                    ->state(fn (Bet $record): ?string => $record->payout_amount !== null ? (string) $record->payout_amount : $record->cashout?->payout_amount)
                    ->numeric(decimalPlaces: 2)
                    ->color('success')
                    ->placeholder('—'),
                // Only resolved bets have an outcome; nothing is shown before (it isn't stored yet either).
                TextColumn::make('outcome')
                    ->state(fn (Bet $record): ?string => self::outcomeSummary($record))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('net')
                    ->label('Net')
                    ->state(function (Bet $record): ?string {
                        $payout = (string) ($record->payout_amount ?? $record->cashout?->payout_amount ?? '0');
                        $stake = (string) $record->amount;
                        if ($record->status === BetStatus::Lost) {
                            return '-'.number_format((float) $stake, 2);
                        }
                        if ($record->status === BetStatus::Won) {
                            return '+'.number_format((float) bcsub($payout, $stake, 8), 2);
                        }

                        return null;
                    })
                    ->color(fn (Bet $record) => match ($record->status) {
                        BetStatus::Won => 'success',
                        BetStatus::Lost => 'danger',
                        default => 'gray',
                    })
                    ->placeholder('—'),
                TextColumn::make('placed_at')->dateTime('Y-m-d H:i:s')->sortable(),
            ])
            ->filters([
                // What a complaint quotes: the bet, its round, or one of its wallet calls.
                Filter::make('reference')
                    ->schema([
                        TextInput::make('reference')
                            ->label('Bet id, round, tx id or idempotency key')
                            ->placeholder('e.g. 1234, a round UUID or payout:1234'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => self::reference($query, $data['reference'] ?? null))
                    ->indicateUsing(fn (array $data): ?string => filled($data['reference'] ?? null) ? 'Reference: '.$data['reference'] : null),

                SelectFilter::make('status')
                    ->options(collect(BetStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ucfirst($s->value)])),

                SelectFilter::make('game')
                    ->relationship('game', 'code', fn (Builder $query) => AccessControl::scopeGamesToOperator($query))
                    ->preload(),

                SelectFilter::make('operator')
                    ->relationship('operator', 'slug')
                    ->visible(fn (): bool => AccessControl::operatorId() === null)
                    ->searchable()
                    ->preload(),

                SelectFilter::make('player')
                    ->relationship('player', 'external_player_id', fn (Builder $query) => AccessControl::scopeToOperator($query))
                    ->searchable(),     // not preloaded — player tables can be huge

                SelectFilter::make('currency')
                    ->options(fn (): array => ReportPage::currencies()),

                // Big wins: risk and support look at these first.
                Filter::make('big_wins')
                    ->schema([
                        TextInput::make('min_payout')->label('Payout at least')->numeric()->minValue(0),
                        TextInput::make('min_multiplier')->label('Multiplier at least')->numeric()->minValue(0)->suffix('x'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(is_numeric($data['min_payout'] ?? null), fn (Builder $q) => $q->where('payout_amount', '>=', (string) $data['min_payout']))
                        ->when(is_numeric($data['min_multiplier'] ?? null), fn (Builder $q) => $q->where('multiplier', '>=', (string) $data['min_multiplier'])))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        is_numeric($data['min_payout'] ?? null) ? 'Payout ≥ '.$data['min_payout'] : null,
                        is_numeric($data['min_multiplier'] ?? null) ? 'Multiplier ≥ '.$data['min_multiplier'].'x' : null,
                    ]))),

                DateRangeFilter::make('placed_at', 'Placed'),
                DateRangeFilter::make('settled_at', 'Settled'),
            ])
            ->headerActions([
                ExportAction::make()
                    ->authorize(fn (): bool => (bool) auth()->user()?->can('bets.export'))
                    ->exporter(BetExporter::class)
                    ->label('Export')
                    ->icon('heroicon-o-arrow-down-tray'),
            ])
            // A row opens its bet: the replay, the fairness check, the money and the round in words.
            ->recordUrl(fn (Bet $record): string => static::getUrl('view', ['record' => $record]))
            ->recordActions([
                Action::make('replay')
                    ->label('Replay')
                    ->icon('heroicon-m-play')
                    ->color('primary')
                    ->url(fn (Bet $record): string => static::getUrl('view', ['record' => $record, 'autoplay' => 1]))
                    ->visible(fn (Bet $record): bool => app(BetReplay::class)->replayable($record)),
            ])
            ->defaultSort('id', 'desc')
            ->deferLoading()
            ->persistFiltersInSession()
            ->persistSortInSession();
    }

    /**
     * Exact matches only: a bet id, a round UUID, the bet's idempotency key or wallet tx id,
     * or the tx_id / idempotency key of any of its wallet calls (what the operator saw).
     *
     * @param  Builder<Bet>  $query
     * @return Builder<Bet>
     */
    private static function reference(Builder $query, mixed $reference): Builder
    {
        $reference = is_string($reference) ? trim($reference) : '';
        if ($reference === '') {
            return $query;
        }

        $calls = WalletTransaction::query()->select('bet_id')->whereNotNull('bet_id');

        return $query->where(function (Builder $q) use ($reference, $calls): void {
            $q->where('idempotency_key', $reference)
                ->orWhere('external_tx_id', $reference)
                ->orWhereIn('id', (clone $calls)->where('idempotency_key', $reference));
            if (ctype_digit($reference) && strlen($reference) < 19) {
                $q->orWhere($q->getModel()->getQualifiedKeyName(), (int) $reference)
                    ->orWhereIn('id', (clone $calls)->whereKey((int) $reference));
            }
            // round_uuid is a uuid column: Postgres refuses to compare it with anything else.
            if (Str::isUuid($reference)) {
                $q->orWhereHas('round', fn (Builder $r) => $r->where('round_uuid', strtolower($reference)));
            }
        });
    }

    /** A one-line view of a resolved bet's outcome, e.g. "roll 44.30 · under 50.00". */
    private static function outcomeSummary(Bet $record): ?string
    {
        $outcome = $record->getAttribute('outcome');
        if (! is_array($outcome) || ! in_array($record->getAttribute('status'), [BetStatus::Won, BetStatus::Lost], true)) {
            return null;
        }

        if (isset($outcome['roll'])) {
            return "roll {$outcome['roll']} · {$outcome['direction']} {$outcome['target']}";
        }

        return collect($outcome)->filter(fn (mixed $v): bool => is_scalar($v))->map(fn (mixed $v, string $k): string => "{$k} {$v}")->implode(' · ');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBets::route('/'),
            'view' => Pages\ViewBet::route('/{record}'),
        ];
    }
}

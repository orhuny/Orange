<?php

declare(strict_types=1);

namespace App\Filament\Exports;

use App\Domain\Wallet\Models\WalletTransaction;
use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Database\Eloquent\Builder;

/** The wallet ledger as finance needs it: one line per wallet call, with the wallet's answer. */
class WalletTransactionExporter extends Exporter
{
    protected static ?string $model = WalletTransaction::class;

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('id')->label('Wallet tx id'),
            ExportColumn::make('created_at')->label('Sent at (UTC)'),
            ExportColumn::make('operator.slug')->label('Operator'),
            ExportColumn::make('player.external_player_id')->label('Player'),
            ExportColumn::make('type')->label('Type'),
            ExportColumn::make('amount')->label('Amount'),
            ExportColumn::make('currency')->label('Currency'),
            ExportColumn::make('operator_callback_status')->label('Wallet status'),
            ExportColumn::make('answered_at')->label('Answered at (UTC)'),
            ExportColumn::make('reconcile_attempts')->label('Retries'),
            ExportColumn::make('bet_id')->label('Bet id'),
            ExportColumn::make('bet.game.code')->label('Game'),
            ExportColumn::make('idempotency_key')->label('Idempotency key'),
        ];
    }

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['operator:id,slug', 'player:id,external_player_id', 'bet:id,game_id', 'bet.game:id,code']);
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = 'Your wallet ledger export has finished: '.number_format($export->successful_rows).' rows are ready to download.';

        if ($failed = $export->getFailedRowsCount()) {
            $body .= ' '.number_format($failed).' row(s) failed to export.';
        }

        return $body;
    }
}

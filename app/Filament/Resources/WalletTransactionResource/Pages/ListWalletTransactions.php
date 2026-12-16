<?php

declare(strict_types=1);

namespace App\Filament\Resources\WalletTransactionResource\Pages;

use App\Filament\Resources\WalletTransactionResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Enums\Width;

class ListWalletTransactions extends ListRecords
{
    protected static string $resource = WalletTransactionResource::class;

    protected static ?string $title = 'Wallet ledger';

    public function getSubheading(): string
    {
        return 'Every stake debit, win credit and refund sent to an operator\'s wallet, and whether it confirmed it.';
    }

    public function getMaxContentWidth(): Width|string|null
    {
        return Width::Full;
    }
}

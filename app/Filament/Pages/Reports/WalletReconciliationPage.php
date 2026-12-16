<?php

declare(strict_types=1);

namespace App\Filament\Pages\Reports;

use App\Domain\Reporting\Csv;
use App\Domain\Reporting\Money;
use App\Domain\Reporting\WalletReconciliation;
use App\Filament\Reports\ReportPage;
use App\Filament\Resources\BetResource;
use App\Filament\Resources\WalletTransactionResource;
use App\Support\AccessControl;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Finance's and support's reconciliation: per operator and currency, the period's bets
 * against what the wallet confirmed for them, the ledger itself, and what still needs
 * the wallet or a person: unconfirmed wins and refunds, retries given up on, and any win
 * that never got a credit.
 */
class WalletReconciliationPage extends ReportPage
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Wallet reconciliation';

    protected static ?string $title = 'Wallet reconciliation';

    protected static ?string $slug = 'reports/reconciliation';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.reports.reconciliation';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('reconciliation.view');
    }

    public function getSubheading(): string
    {
        return 'The bets against the wallet ledger, whole UTC days. Every stake is a debit, every win a credit, every refund a rollback, each confirmed by the operator\'s wallet.';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(['md' => 2, 'xl' => 4])->schema([
                self::fromField(),
                self::untilField(),
                self::currencyField(),
                self::operatorField(),
            ]),
        ]);
    }

    protected function reconciliation(): WalletReconciliation
    {
        return new WalletReconciliation($this->period(), $this->currency(), $this->operatorId());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $reconciliation = $this->reconciliation();
        $user = auth()->user();

        return [
            'period' => $reconciliation->period,
            'rows' => $reconciliation->rows(),
            'unconfirmed' => $reconciliation->unconfirmed(),
            'unconfirmedCount' => $reconciliation->unconfirmedCount(),
            'gaveUp' => $reconciliation->unconfirmedCount(gaveUp: true),
            'missing' => $reconciliation->winsWithoutCredit(),
            'missingCount' => $reconciliation->winsWithoutCreditCount(),
            'maxAttempts' => WalletReconciliation::maxAttempts(),
            'betUrl' => fn (int|string $id): ?string => $user?->can('bets.view') ? BetResource::getUrl('view', ['record' => $id]) : null,
            'ledgerUrl' => $user?->can('wallet.view') ? WalletTransactionResource::getUrl('index') : null,
            'showOperator' => AccessControl::operatorId() === null,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->download()),
        ];
    }

    protected function download(): StreamedResponse
    {
        $reconciliation = $this->reconciliation();
        $lines = (function () use ($reconciliation): iterable {
            yield ['Operator', 'Operator slug', 'Currency', 'Bets: stake', 'Stake not confirmed', 'Bets: wins', 'Wins not confirmed',
                'Ledger: debited', 'Ledger: credited', 'Ledger: refunded', 'Ledger: net', 'Awaiting wallet (calls)', 'Awaiting wallet (amount)',
                'Retries given up', 'Refused or unanswered stakes'];
            foreach ($reconciliation->rows() as $row) {
                yield [$row['operator'], $row['slug'], $row['currency'], Money::plain($row['bet_stake']), Money::plain($row['stake_unconfirmed']),
                    Money::plain($row['bet_wins']), Money::plain($row['wins_unconfirmed']), Money::plain($row['debited']), Money::plain($row['credited']),
                    Money::plain($row['refunded']), Money::plain($row['net']), $row['unconfirmed'], Money::plain($row['unconfirmed_amount']),
                    $row['gave_up'], $row['failed_debits']];
            }
        })();

        return $this->audited(Csv::download($lines, "wallet-reconciliation_{$reconciliation->period->slug()}.csv"));
    }
}

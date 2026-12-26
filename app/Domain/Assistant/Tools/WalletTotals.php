<?php

declare(strict_types=1);

namespace App\Domain\Assistant\Tools;

use App\Domain\Reporting\WalletReconciliation;
use App\Models\User;

/**
 * The wallet reconciliation's totals (Reports > Wallet reconciliation), per operator and
 * currency. Its lists of single unconfirmed calls name players, so only their counts are given.
 */
final class WalletTotals extends Tool
{
    public function name(): string
    {
        return 'wallet_reconciliation';
    }

    public function permission(): string
    {
        return 'reconciliation.view';
    }

    protected function description(): string
    {
        return <<<'TEXT'
            The wallet reconciliation, the same figures as the panel's Wallet reconciliation page, per operator and currency.
            Each bet's stake is a debit sent to the operator's wallet, each win a credit, each refund a rollback; the wallet confirms them.
            Per row: bet_stake / bet_wins of bets in the period, and how much of each the wallet has not confirmed (stake_unconfirmed, wins_unconfirmed);
            debited / credited / refunded = wallet calls made in the period that the wallet confirmed; net = what the operator's wallet kept (debited - credited - refunded);
            unconfirmed / unconfirmed_amount = credits and rollbacks made in the period still not confirmed; gave_up = those whose automatic retries ran out (they need a person); failed_debits = stakes the wallet refused.
            The counts at the end cover every day up to the end of the period: credits and rollbacks still unconfirmed (money players are still owed), those whose retries gave up, and won bets with no credit at all (should always be 0).
            Single transactions are never listed here: for those, point the user to the Wallet reconciliation page.
            TEXT;
    }

    protected function properties(): array
    {
        return [
            ...self::periodProperties(),
            'currency' => self::currencyProperty(),
            'operator' => self::operatorProperty(),
        ];
    }

    public function run(array $input, User $user): array
    {
        $period = self::period($input);
        $operator = self::operator($input, $user);
        $currency = self::currency($input);

        $report = new WalletReconciliation($period, $currency, $operator?->id);
        $money = ['bet_stake', 'stake_unconfirmed', 'bet_wins', 'wins_unconfirmed', 'debited', 'credited', 'refunded', 'net', 'unconfirmed_amount'];

        return [
            'period' => self::periodOut($period),
            'filters' => array_filter(['currency' => $currency, 'operator' => $operator?->name]),
            'rows' => array_map(function (array $row) use ($money): array {
                $out = ['operator' => $row['operator'], 'currency' => $row['currency']];
                foreach ($money as $key) {
                    $out[$key] = self::amount($row[$key]);
                }

                return $out + [
                    'unconfirmed' => $row['unconfirmed'],
                    'gave_up' => $row['gave_up'],
                    'failed_debits' => $row['failed_debits'],
                ];
            }, array_slice($report->rows(), 0, self::maxRows())),
            'up_to_period_end' => [
                'credits_and_rollbacks_unconfirmed' => $report->unconfirmedCount(),
                'of_which_retries_gave_up' => $report->unconfirmedCount(gaveUp: true),
                'won_bets_without_credit' => $report->winsWithoutCreditCount(),
            ],
        ];
    }

    public function label(array $input): string
    {
        return 'Wallet reconciliation, '.self::periodLabel($input);
    }
}

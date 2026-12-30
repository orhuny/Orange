<?php

// Stand-in operator wallet for `php artisan loadtest:bets`: says yes to every wallet call (debit,
// credit, balance), after LOADTEST_WALLET_MS milliseconds, so a load test moves no real money.
// Served by `php -S 127.0.0.1:<port>` for the length of the test only.

$ms = (int) (getenv('LOADTEST_WALLET_MS') ?: 0);
if ($ms > 0) {
    usleep($ms * 1000);
}

header('Content-Type: application/json');
echo '{"balance_after":"1000000.00","balance":"1000000.00"}';

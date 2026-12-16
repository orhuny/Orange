<?php

declare(strict_types=1);

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameRound;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\Reporting\Csv;
use App\Domain\Reporting\FinancialReport;
use App\Domain\Reporting\Money;
use App\Domain\Reporting\ReportPeriod;
use App\Domain\Reporting\WalletReconciliation;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Exports\BetExporter;
use App\Filament\Pages\Reports\FinancialReportPage;
use App\Filament\Pages\Reports\WalletReconciliationPage;
use App\Filament\Resources\BetResource\Pages\ListBets;
use App\Filament\Resources\PlayerResource\Pages\ViewPlayer;
use App\Filament\Resources\PlayerResource\RelationManagers\WalletTransactionsRelationManager;
use App\Filament\Resources\WalletTransactionResource;
use App\Filament\Resources\WalletTransactionResource\Pages\ListWalletTransactions;
use App\Models\User;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Carbon::setTestNow('2026-12-15 12:00:00');
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/** A bet already settled (or in the given status) at $at, with its payout. */
function reportBet(Operator $operator, Game $game, string $stake, string $payout, string $at, array $extra = []): Bet
{
    $currency = $extra['currency'] ?? 'EUR';
    $player = $extra['player'] ?? Player::factory()->create(['operator_id' => $operator->id, 'currency' => $currency]);
    unset($extra['player']);
    $won = bccomp($payout, '0', 8) > 0;

    return Bet::factory()->create([
        'operator_id' => $operator->id,
        'player_id' => $player->id,
        'game_id' => $game->id,
        'round_id' => null,
        'amount' => $stake,
        'currency' => $currency,
        'status' => $won ? BetStatus::Won : BetStatus::Lost,
        'multiplier' => $won ? bcdiv($payout, $stake, 4) : '0',
        'payout_amount' => $payout,
        'placed_at' => $at,
        'settled_at' => $at,
        ...$extra,
    ]);
}

function walletCall(Bet $bet, WalletTransactionType $type, string $amount, WalletCallbackStatus $status, int $attempts = 0): WalletTransaction
{
    $tx = WalletTransaction::factory()->create([
        'operator_id' => $bet->operator_id,
        'player_id' => $bet->player_id,
        'bet_id' => $bet->id,
        'type' => $type,
        'amount' => $amount,
        'currency' => $bet->currency,
        'operator_callback_status' => $status,
        'idempotency_key' => match ($type) {
            WalletTransactionType::Debit => "bet:{$bet->idempotency_key}",
            WalletTransactionType::Credit => "payout:{$bet->id}",
            WalletTransactionType::Rollback => "rollback:{$bet->id}",
        },
    ]);
    $tx->forceFill(['reconcile_attempts' => $attempts, 'created_at' => $bet->placed_at])->save();

    return $tx;
}

function reportPeriod(string $from, string $until): ReportPeriod
{
    return ReportPeriod::fromInput($from, $until);
}

it('adds up settled bets by day, each currency on its own rows', function (): void {
    $operator = Operator::factory()->create();
    $game = Game::factory()->create();

    reportBet($operator, $game, '10', '0', '2026-12-10 09:00:00');
    reportBet($operator, $game, '5', '12.5', '2026-12-10 23:59:59');
    reportBet($operator, $game, '20', '0', '2026-12-11 00:00:00');
    reportBet($operator, $game, '7', '0', '2026-12-10 10:00:00', ['currency' => 'USD']);
    // Not counted: still open, rolled back, or settled outside the period.
    reportBet($operator, $game, '100', '0', '2026-12-10 11:00:00', ['status' => BetStatus::Placed, 'settled_at' => null, 'payout_amount' => null]);
    reportBet($operator, $game, '50', '0', '2026-12-10 12:00:00', ['status' => BetStatus::RolledBack]);
    reportBet($operator, $game, '30', '0', '2026-12-12 00:00:00');
    reportBet($operator, $game, '30', '0', '2026-12-09 23:59:59');

    $report = new FinancialReport(reportPeriod('2026-12-10', '2026-12-11'), 'day');
    $rows = collect($report->rows())->map(fn (array $r): array => [$r['key'], $r['currency'], $r['bets'], $r['stake'], $r['wins'], $r['ggr'], $r['rtp']])->all();

    expect($rows)->toBe([
        ['2026-12-10', 'EUR', 2, '15.00000000', '12.50000000', '2.50000000', '83.33'],
        ['2026-12-10', 'USD', 1, '7.00000000', '0.00000000', '7.00000000', '0.00'],
        ['2026-12-11', 'EUR', 1, '20.00000000', '0.00000000', '20.00000000', '0.00'],
    ]);

    $totals = collect($report->totals())->keyBy('currency');
    expect($totals['EUR'])->toMatchArray(['bets' => 3, 'players' => 3, 'stake' => '35.00000000', 'wins' => '12.50000000', 'ggr' => '22.50000000', 'rtp' => '35.71'])
        ->and($totals['USD']['stake'])->toBe('7.00000000');

    // One currency only.
    expect(collect((new FinancialReport(reportPeriod('2026-12-10', '2026-12-11'), 'day', 'USD'))->rows())->pluck('currency')->unique()->all())->toBe(['USD']);
});

it('groups by operator, game, month and player, and sorts by any column', function (): void {
    $alpha = Operator::factory()->create(['name' => 'Alpha', 'slug' => 'alpha']);
    $beta = Operator::factory()->create(['name' => 'Beta', 'slug' => 'beta']);
    $dice = Game::factory()->create(['name' => 'Dice', 'rtp_target' => 0.99, 'house_edge' => 0.01]);
    $crash = Game::factory()->create(['name' => 'Crash', 'rtp_target' => 0.97]);
    $lucky = Player::factory()->create(['operator_id' => $alpha->id, 'external_player_id' => 'lucky-1']);

    reportBet($alpha, $dice, '100', '0', '2026-12-10 10:00:00');
    reportBet($alpha, $crash, '10', '50', '2026-12-10 10:00:00', ['player' => $lucky]);
    reportBet($beta, $dice, '40', '80', '2026-12-11 10:00:00', ['player' => Player::factory()->create(['operator_id' => $beta->id, 'external_player_id' => 'zed-9'])]);

    $p = reportPeriod('2026-12-01', '2026-12-15');

    $operators = (new FinancialReport($p, 'operator'))->rows();
    expect(collect($operators)->map(fn (array $r): array => [$r['label'], $r['detail'], $r['stake'], $r['ggr']])->all())->toBe([
        ['Alpha', 'alpha', '110.00000000', '60.00000000'],
        ['Beta', 'beta', '40.00000000', '-40.00000000'],
    ]);

    $games = collect((new FinancialReport($p, 'game', sort: 'key'))->rows());
    expect($games->pluck('label')->all())->toBe(['Crash', 'Dice'])
        ->and($games[0])->toMatchArray(['rtp' => '500.00', 'target' => '97.00', 'delta' => '403.00'])
        ->and($games[1])->toMatchArray(['stake' => '140.00000000', 'wins' => '80.00000000', 'rtp' => '57.14', 'target' => '99.00', 'delta' => '-41.86']);

    expect(collect((new FinancialReport($p, 'month'))->rows())->pluck('key')->all())->toBe(['2026-12']);

    // The biggest winners first: lowest GGR.
    $players = collect((new FinancialReport($p, 'player', sort: 'ggr', direction: 'asc'))->rows());
    expect($players->first())->toMatchArray(['label' => 'lucky-1', 'detail' => 'alpha', 'ggr' => '-40.00000000'])
        ->and($players->pluck('ggr')->all())->toBe(['-40.00000000', '-40.00000000', '100.00000000']);

    // Narrowed to one operator and one game.
    $one = (new FinancialReport($p, 'day', operatorId: $alpha->id, gameId: $dice->id))->totals();
    expect($one)->toHaveCount(1)->and($one[0]['stake'])->toBe('100.00000000');
});

it('downloads the report as CSV, totals included and formulas defused', function (): void {
    $operator = Operator::factory()->create();
    $game = Game::factory()->create();
    $player = Player::factory()->create(['operator_id' => $operator->id, 'external_player_id' => '=HYPERLINK("x")']);
    reportBet($operator, $game, '1.5', '0.3495', '2026-12-10 10:00:00', ['player' => $player]);

    $lines = iterator_to_array((new FinancialReport(reportPeriod('2026-12-10', '2026-12-10'), 'player'))->csv(), false);

    expect($lines[0])->toBe(['Player', 'Operator', 'Currency', 'Bets', 'Stake', 'Wins', 'GGR', 'RTP %'])
        ->and(array_slice($lines[1], 2))->toBe(['EUR', 1, '1.50', '0.3495', '1.1505', '23.30'])
        ->and($lines[2][0])->toBe('Total')
        ->and(Csv::cell($lines[1][0]))->toBe('\'=HYPERLINK("x")')
        ->and(Csv::cell('-12.50'))->toBe('-12.50');
});

it('does exact money maths', function (): void {
    expect(Money::of(0.1 + 0.2))->toBe('0.30000000')
        ->and(Money::of('12.345678919'))->toBe('12.34567891')
        ->and(Money::rtp('96.465', '100'))->toBe('96.47')
        ->and(Money::rtp('1', '0'))->toBeNull()
        ->and(Money::round('-1.005', 2))->toBe('-1.01')
        ->and(Money::plain('-0.30000000'))->toBe('-0.30')
        ->and(Money::plain('12.00000000'))->toBe('12.00');
});

it('opens the financial report for finance, operator users only seeing their own operator', function (): void {
    $mine = Operator::factory()->create(['name' => 'Mine']);
    $theirs = Operator::factory()->create(['name' => 'Theirs']);
    $game = Game::factory()->create();
    reportBet($mine, $game, '111', '0', '2026-12-14 10:00:00');
    reportBet($theirs, $game, '999', '0', '2026-12-14 10:00:00');

    actingAs(User::factory()->withRole('Finance')->create());
    get('/admin/reports/financial')->assertOk();
    Livewire::test(FinancialReportPage::class)
        ->set('filters.group', 'operator')
        ->assertSee('Mine')->assertSee('Theirs')->assertSee('999.00')
        ->call('sortBy', 'ggr')
        ->assertSet('sort', 'ggr')
        ->callAction('download')
        ->assertFileDownloaded('financial-report_by-operator_2026-12-09_2026-12-15.csv');

    actingAs(User::factory()->withRole('Operator Viewer')->create(['operator_id' => $mine->id]));
    Livewire::test(FinancialReportPage::class)
        // An operator user can't pick another operator, even through the URL state.
        ->set('filters', ['group' => 'operator', 'operator' => $theirs->id])
        ->assertSee('111.00')->assertDontSee('999.00')->assertDontSee('Theirs');

    actingAs(User::factory()->withRole('Support')->create());
    get('/admin/reports/financial')->assertForbidden();
});

it('reconciles the bets with the wallet ledger and lists what is still owed', function (): void {
    $operator = Operator::factory()->create(['name' => 'Acme']);
    $game = Game::factory()->create();

    $lost = reportBet($operator, $game, '10', '0', '2026-12-14 10:00:00');
    walletCall($lost, WalletTransactionType::Debit, '10', WalletCallbackStatus::Completed);

    $unpaid = reportBet($operator, $game, '5', '12.5', '2026-12-14 10:01:00');
    walletCall($unpaid, WalletTransactionType::Debit, '5', WalletCallbackStatus::Completed);
    $failedCredit = walletCall($unpaid, WalletTransactionType::Credit, '12.5', WalletCallbackStatus::Failed, attempts: WalletReconciliation::maxAttempts());

    $noCredit = reportBet($operator, $game, '2', '4', '2026-12-14 10:02:00');
    walletCall($noCredit, WalletTransactionType::Debit, '2', WalletCallbackStatus::Completed);

    $voided = reportBet($operator, $game, '3', '0', '2026-12-14 10:03:00', ['status' => BetStatus::RolledBack]);
    walletCall($voided, WalletTransactionType::Debit, '3', WalletCallbackStatus::Completed);
    walletCall($voided, WalletTransactionType::Rollback, '3', WalletCallbackStatus::Completed);

    $reconciliation = new WalletReconciliation(reportPeriod('2026-12-14', '2026-12-14'));
    $row = $reconciliation->rows()[0];

    expect($row)->toMatchArray([
        'operator' => 'Acme',
        'currency' => 'EUR',
        'bet_stake' => '17.00000000',
        'stake_unconfirmed' => '0.00000000',
        'bet_wins' => '16.50000000',
        'wins_unconfirmed' => '16.50000000',
        'debited' => '20.00000000',
        'credited' => '0.00000000',
        'refunded' => '3.00000000',
        'net' => '17.00000000',
        'unconfirmed' => 1,
        'unconfirmed_amount' => '12.50000000',
        'gave_up' => 1,
        'failed_debits' => 0,
    ]);
    expect(collect($reconciliation->unconfirmed())->pluck('id')->all())->toBe([$failedCredit->id])
        ->and($reconciliation->unconfirmedCount(gaveUp: true))->toBe(1)
        ->and(collect($reconciliation->winsWithoutCredit())->pluck('id')->all())->toBe([$noCredit->id]);

    actingAs(User::factory()->withRole('Support')->create());
    get('/admin/reports/reconciliation')->assertOk();
    Livewire::test(WalletReconciliationPage::class)
        ->set('filters', ['from' => '2026-12-14', 'until' => '2026-12-14'])
        ->assertSee('Acme')->assertSee('Wins with no credit')->assertSee('#'.$noCredit->id)->assertSee('given up')
        ->callAction('download')
        ->assertFileDownloaded('wallet-reconciliation_2026-12-14_2026-12-14.csv');
});

it('lists the wallet ledger with lookups by reference, scoped to the operator', function (): void {
    $mine = Operator::factory()->create();
    $theirs = Operator::factory()->create();
    $game = Game::factory()->create();
    $bet = reportBet($mine, $game, '5', '12.5', '2026-12-14 10:00:00');
    $debit = walletCall($bet, WalletTransactionType::Debit, '5', WalletCallbackStatus::Completed);
    $credit = walletCall($bet, WalletTransactionType::Credit, '12.5', WalletCallbackStatus::Failed, attempts: WalletReconciliation::maxAttempts());
    $other = walletCall(reportBet($theirs, $game, '1', '0', '2026-12-14 10:00:00'), WalletTransactionType::Debit, '1', WalletCallbackStatus::Completed);

    actingAs(User::factory()->withRole('Finance')->create());
    get('/admin/wallet-transactions')->assertOk();
    Livewire::test(ListWalletTransactions::class)->loadTable()
        ->assertCanSeeTableRecords([$debit, $credit, $other])
        ->filterTable('reference', ['reference' => "payout:{$bet->id}"])
        ->assertCanSeeTableRecords([$credit])->assertCanNotSeeTableRecords([$debit, $other])
        ->resetTableFilters()
        ->filterTable('gave_up', true)
        ->assertCanSeeTableRecords([$credit])->assertCanNotSeeTableRecords([$debit, $other]);
    expect(WalletTransactionResource::getNavigationBadge())->toBe('1');

    // (Filters persist in the session, which this test shares between both users.)
    actingAs(User::factory()->withRole('Operator Viewer')->create(['operator_id' => $theirs->id]));
    Livewire::test(ListWalletTransactions::class)->resetTableFilters()->loadTable()
        ->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$debit, $credit]);
});

it('finds a bet by any reference a complaint quotes, and filters big wins', function (): void {
    $operator = Operator::factory()->create();
    $round = GameRound::factory()->create();
    $bet = reportBet($operator, $round->game, '2', '250', '2026-12-14 10:00:00', ['round_id' => $round->id]);
    $small = reportBet($operator, $round->game, '2', '3', '2026-12-14 10:00:00');
    walletCall($bet, WalletTransactionType::Credit, '250', WalletCallbackStatus::Completed);

    actingAs(User::factory()->withRole('Support')->create());
    $list = Livewire::test(ListBets::class)->loadTable();
    foreach ([(string) $bet->id, $bet->idempotency_key, "payout:{$bet->id}", strtoupper($round->round_uuid)] as $reference) {
        $list->filterTable('reference', ['reference' => $reference])
            ->assertCanSeeTableRecords([$bet])->assertCanNotSeeTableRecords([$small]);
    }
    $list->resetTableFilters()
        ->filterTable('big_wins', ['min_multiplier' => '100'])
        ->assertCanSeeTableRecords([$bet])->assertCanNotSeeTableRecords([$small]);
});

it('exports the payout and net of every game, not only crash', function (): void {
    $bet = reportBet(Operator::factory()->create(), Game::factory()->create(['type' => 'dice']), '2', '3.96', '2026-12-14 10:00:00');
    $exporter = new BetExporter(new Export, ['payout_amount' => 'Payout amount', 'multiplier' => 'Multiplier x', 'net' => 'Net'], []);

    expect($exporter($bet->fresh()))->toBe(['3.96000000', '1.9800', '+1.96']);
});

it('shows support a player: their money, bets, wallet calls and sessions', function (): void {
    $operator = Operator::factory()->create();
    $player = Player::factory()->create(['operator_id' => $operator->id, 'external_player_id' => 'p-42']);
    $game = Game::factory()->create();
    $bet = reportBet($operator, $game, '5', '12.5', '2026-12-14 10:00:00', ['player' => $player]);
    $credit = walletCall($bet, WalletTransactionType::Credit, '12.5', WalletCallbackStatus::Failed);

    actingAs(User::factory()->withRole('Support')->create());
    get("/admin/players/{$player->id}")->assertOk()
        ->assertSee('Player p-42')->assertSee('Awaiting the wallet')->assertSee('12.50');
    Livewire::test(WalletTransactionsRelationManager::class, ['ownerRecord' => $player, 'pageClass' => ViewPlayer::class])
        ->loadTable()->assertCanSeeTableRecords([$credit]);

    // Another operator's user can't open the player.
    actingAs(User::factory()->withRole('Operator Viewer')->create(['operator_id' => Operator::factory()->create()->id]));
    get("/admin/players/{$player->id}")->assertNotFound();
});

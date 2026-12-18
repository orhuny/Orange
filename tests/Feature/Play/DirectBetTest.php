<?php

declare(strict_types=1);

use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Enums\GameAccess;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Cashout;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\GameRound;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Models\OperatorGameLimit;
use App\Domain\Game\Services\CashoutService;
use App\Domain\Game\Services\RoundOrchestrator;
use App\Domain\Launch\Services\LaunchService;
use App\Domain\Launch\Services\PlaySessionService;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Jobs\DispatchWalletCallbackJob;
use App\Domain\Wallet\Models\WalletTransaction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

// Direct play: a bet counts only once the operator confirms its stake debit.

beforeEach(function (): void {
    Cache::flush();
    config()->set('wallet.callback.retry_backoff_ms', 1);
});
afterEach(fn () => Carbon::setTestNow());

/** @return array{0: Operator, 1: Game, 2: GameRound, 3: string} */
function directPlay(?Game $game = null, bool $lobby = false): array
{
    $operator = Operator::factory()->create(['callback_base_url' => 'https://wallet.test/w']);
    $game ??= Game::factory()->create(['code' => 'crash', 'slug' => 'crash']);
    $orchestrator = app(RoundOrchestrator::class);
    $round = $orchestrator->openBetting($orchestrator->create($game));
    if ($game->getAttribute('access') === GameAccess::All) {
        OperatorGame::factory()->direct()->create(['operator_id' => $operator->id, 'game_id' => $game->id]);
    }
    $token = app(LaunchService::class)->issue($operator, $lobby ? null : $game, 'p-1', 'EUR')->token;
    [, $bearer] = app(PlaySessionService::class)->exchange($token);

    return [$operator, $game, $round, $bearer];
}

/**
 * @param  array<string, mixed>  $body
 * @return TestResponse<Response>
 */
function directBet(string $bearer, array $body = ['amount' => '2.00'], string $code = 'crash', string $key = 'browser-key-0001'): TestResponse
{
    return postJson("/play-api/games/{$code}/bets", $body, ['Authorization' => "Bearer {$bearer}", 'Idempotency-Key' => $key]);
}

it('places the bet once the operator accepts the stake debit', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [, , $round, $bearer] = directPlay();

    directBet($bearer, ['amount' => '2.00', 'params' => ['auto_cashout_at' => '2.00']])
        ->assertCreated()
        ->assertJsonPath('status', 'placed')
        ->assertJsonPath('round_uuid', $round->round_uuid)
        ->assertJsonPath('auto_cashout_at', '2.00')
        ->assertJsonPath('player_balance', '98.00');

    $bet = Bet::sole();
    expect($bet->status)->toBe(BetStatus::Placed)
        ->and($bet->idempotency_key)->toBe('ps-browser-key-0001')
        ->and((string) $round->fresh()->total_bet_amount)->toBe('2.00000000');
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/wallet/debit') && $r['tx_id'] === 'bet:ps-browser-key-0001');
});

it('rejects the bet when the operator refuses the stake, and takes nothing', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['error' => 'insufficient_funds'], 402)]);
    [, , $round, $bearer] = directPlay();

    directBet($bearer)
        ->assertStatus(402)
        ->assertJsonPath('error', 'wallet_rejected')
        ->assertJsonPath('reason', 'insufficient_funds');

    expect(Bet::sole()->status)->toBe(BetStatus::Rejected)
        ->and((string) $round->fresh()->total_bet_amount)->toBe('0.00000000');
    // A refusal is an answer: it is never sent again.
    Http::assertSentCount(1);
});

/** @return list<string> the tx_id of every debit sent, in order */
function debitTxIdsSent(): array
{
    return Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/wallet/debit'))
        ->map(fn (array $pair): string => $pair[0]['tx_id'])
        ->values()
        ->all();
}

/** @return array<string, mixed> what Orange recorded about the stake debit's call */
function debitResponse(): array
{
    return (array) WalletTransaction::query()->where('type', WalletTransactionType::Debit)->sole()->getAttribute('operator_response');
}

it('sends a stake debit it could not deliver once more, with the same tx_id', function (Closure $firstAnswer): void {
    Http::fakeSequence('wallet.test/w/wallet/debit')
        ->pushResponse($firstAnswer())
        ->push(['balance_after' => '98.00'], 200);
    [, , , $bearer] = directPlay();

    directBet($bearer)->assertCreated()->assertJsonPath('player_balance', '98.00');

    expect(debitTxIdsSent())->toBe(['bet:ps-browser-key-0001', 'bet:ps-browser-key-0001'])
        ->and(Bet::sole()->status)->toBe(BetStatus::Placed)
        ->and(debitResponse()['attempts'])->toBe(2);
})->with([
    'unreachable' => fn (): Closure => fn () => Http::failedConnection('cURL error 7: Failed to connect to wallet.test port 443'),
    'a proxy error' => fn (): Closure => fn () => Http::response('<html>502 Bad Gateway</html>', 502),
]);

it('answers wallet_unavailable after two unanswered debits, saying why', function (): void {
    Http::fake([
        'wallet.test/w/wallet/debit' => Http::failedConnection(),
        'wallet.test/*' => Http::response(['ok' => true], 200),
    ]);
    [, , , $bearer] = directPlay();

    directBet($bearer)->assertStatus(503)->assertJsonPath('error', 'wallet_unavailable');

    $debit = WalletTransaction::query()->where('type', WalletTransactionType::Debit)->sole();
    expect(debitTxIdsSent())->toHaveCount(2)
        ->and($debit->operator_callback_status)->toBe(WalletCallbackStatus::Failed)
        ->and(debitResponse()['attempts'])->toBe(2)
        ->and(debitResponse()['reason'])->toBe('dns')
        ->and(Bet::sole()->status)->toBe(BetStatus::RolledBack);
});

it('does not send a debit again when too little time is left before its deadline', function (): void {
    config()->set('wallet.debit.timeout_seconds', 0.5);
    config()->set('wallet.debit.deadline_seconds', 0.5);
    config()->set('wallet.debit.min_retry_seconds', 0.4);
    Http::fake([
        'wallet.test/w/wallet/debit' => function () {
            usleep(150_000);

            return Http::response(['error' => 'down'], 503);
        },
        'wallet.test/*' => Http::response(['ok' => true], 200),
    ]);
    [, , , $bearer] = directPlay();

    directBet($bearer)->assertStatus(503)->assertJsonPath('error', 'wallet_unavailable');

    expect(debitTxIdsSent())->toHaveCount(1)
        ->and(debitResponse()['reason'])->toBe('http_503');
});

it('rolls the bet back when the operator does not answer', function (): void {
    Http::fake([
        'wallet.test/w/wallet/debit' => Http::response(['error' => 'down'], 503),
        'wallet.test/*' => Http::response(['ok' => true], 200),
    ]);
    [, , $round, $bearer] = directPlay();

    directBet($bearer)->assertStatus(503)->assertJsonPath('error', 'wallet_unavailable');

    $bet = Bet::sole();
    expect($bet->status)->toBe(BetStatus::RolledBack)
        ->and((string) $round->fresh()->total_bet_amount)->toBe('0.00000000');
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/wallet/rollback') && $r['tx_id'] === "rollback:{$bet->id}");
});

it('counts a stake confirmed after its round crashed as a lost bet', function (): void {
    [, , $round, $bearer] = directPlay();
    // The round starts and crashes while the operator is still answering the debit.
    Http::fake(['wallet.test/*' => function () use ($round) {
        $orchestrator = app(RoundOrchestrator::class);
        $orchestrator->crash($orchestrator->start($round->fresh()));

        return Http::response(['balance_after' => '98.00'], 200);
    }]);

    directBet($bearer)->assertCreated();

    $bet = Bet::sole();
    expect($bet->status)->toBe(BetStatus::Lost)
        ->and((string) $bet->payout_amount)->toBe('0.00000000');
});

it('never cashes out a bet whose stake is still pending', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [, , $round, $bearer] = directPlay();
    directBet($bearer)->assertCreated();
    $bet = Bet::sole();
    $bet->forceFill(['status' => BetStatus::Pending])->save();
    app(RoundOrchestrator::class)->start($round->fresh());

    postJson("/play-api/bets/{$bet->id}/cashout", [], ['Authorization' => "Bearer {$bearer}"])->assertStatus(409);

    expect($bet->fresh()->status)->toBe(BetStatus::Pending);
});

it('cashes out the player\'s own bet, and nobody else\'s', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [, , $round, $bearer] = directPlay();
    $betId = directBet($bearer)->json('bet_id');
    Carbon::setTestNow(now());
    app(RoundOrchestrator::class)->start($round->fresh());
    Carbon::setTestNow(now()->addSeconds(5));
    [, , , $otherBearer] = directPlay(Game::query()->where('code', 'crash')->sole());

    postJson("/play-api/bets/{$betId}/cashout", [], ['Authorization' => "Bearer {$otherBearer}"])->assertNotFound();
    postJson("/play-api/bets/{$betId}/cashout", [], ['Authorization' => "Bearer {$bearer}"])
        ->assertOk()
        ->assertJsonPath('bet_id', $betId);
    expect(Bet::query()->find($betId)?->status)->toBe(BetStatus::Won);
});

it('says at what a bet was cashed out when its auto cash-out got there first', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [, , $round, $bearer] = directPlay();
    $betId = directBet($bearer, ['amount' => '2.00', 'params' => ['auto_cashout_at' => '1.20']])->json('bet_id');
    Carbon::setTestNow(now());
    app(RoundOrchestrator::class)->start($round->fresh());
    Carbon::setTestNow(now()->addSeconds(5));
    app(CashoutService::class)->cashout(Bet::query()->findOrFail($betId), isAuto: true);
    $cashout = Cashout::sole();

    postJson("/play-api/bets/{$betId}/cashout", [], ['Authorization' => "Bearer {$bearer}"])
        ->assertStatus(409)
        ->assertJsonPath('error', 'already_settled')
        ->assertJsonPath('bet_status', 'won')
        // Compared as numbers: a whole multiplier (1.00) comes back as the JSON number 1.
        ->assertJsonPath('cashout.multiplier', fn (mixed $m): bool => (float) $m === (float) $cashout->multiplier)
        ->assertJsonPath('cashout.payout_amount', (string) $cashout->payout_amount)
        ->assertJsonPath('cashout.is_auto', true);
});

it('tells the game page its RTP, the player\'s limits and the stake it starts at', function (): void {
    $game = Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'rtp_target' => 0.97, 'house_edge' => 0.03]);
    [$operator, , , $bearer] = directPlay($game);
    GameLimit::factory()->create(['game_id' => $game->id, 'currency' => 'EUR', 'min_bet' => '0.1', 'max_bet' => '100', 'max_win' => '10000', 'default_bet' => '2']);
    // The operator's own limits only tighten the game's; its default bet replaces the game's.
    $operatorGame = OperatorGame::query()->where('operator_id', $operator->id)->where('game_id', $game->id)->sole();
    OperatorGameLimit::factory()->create(['operator_game_id' => $operatorGame->id, 'currency' => 'EUR', 'max_bet' => '50', 'default_bet' => '5']);

    getJson('/play-api/games/crash', ['Authorization' => "Bearer {$bearer}"])
        ->assertOk()
        ->assertJsonPath('rtp', '0.9700')
        ->assertJsonPath('currency', 'EUR')
        ->assertJsonPath('limits', ['min_bet' => '0.10000000', 'max_bet' => '50.00000000', 'max_win' => '10000.00000000', 'default_bet' => '5.00000000']);

    getJson('/play-api/games/other', ['Authorization' => "Bearer {$bearer}"])->assertNotFound();
});

it('takes one stake for a repeated request with the same key', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [, , , $bearer] = directPlay();

    directBet($bearer)->assertCreated();
    directBet($bearer)->assertCreated();

    expect(Bet::count())->toBe(1)
        ->and(WalletTransaction::query()->where('type', 'debit')->count())->toBe(1);
});

it('lets a session bet only on its own game, or on any enabled game from the lobby', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [$operator, , , $bearer] = directPlay();
    $other = Game::factory()->create(['code' => 'other', 'slug' => 'other']);
    app(RoundOrchestrator::class)->openBetting(app(RoundOrchestrator::class)->create($other));

    directBet($bearer, code: 'other')->assertNotFound()->assertJsonPath('error', 'unknown_game');

    $listed = Game::factory()->create(['code' => 'listed', 'slug' => 'listed', 'access' => GameAccess::Listed]);
    [$lobbyOperator, , , $lobbyBearer] = directPlay($listed, lobby: true);
    directBet($lobbyBearer, code: 'listed')->assertStatus(403)->assertJsonPath('error', 'game_not_enabled');
    // Open to every operator, but this one plays it in relay mode until set up for direct play.
    directBet($lobbyBearer, code: 'other', key: 'browser-key-0002')->assertStatus(403)->assertJsonPath('error', 'direct_play_not_enabled');
    OperatorGame::factory()->direct()->create(['operator_id' => $lobbyOperator->id, 'game_id' => $other->id]);
    directBet($lobbyBearer, code: 'other', key: 'browser-key-0003')->assertCreated();
});

it('requires an Idempotency-Key from the page', function (): void {
    [, , , $bearer] = directPlay();

    postJson('/play-api/games/crash/bets', ['amount' => '1.00'], ['Authorization' => "Bearer {$bearer}"])
        ->assertStatus(400)->assertJsonPath('error', 'missing_idempotency_key');
});

it('delays the refund of an unanswered stake so it cannot overtake the debit', function (): void {
    Http::fake(['wallet.test/w/wallet/debit' => Http::response(['error' => 'down'], 503)]);
    [, , , $bearer] = directPlay();
    Queue::fake();

    directBet($bearer)->assertStatus(503);

    Queue::assertPushed(DispatchWalletCallbackJob::class,
        fn ($job): bool => $job->payload['type'] === WalletTransactionType::Rollback
            && $job->payload['reference']['debit_tx_id'] === 'bet:ps-browser-key-0001'
            && $job->delay !== null);
});

it('resolves a direct crash bet a dying process left pending', function (): void {
    Http::fake(['wallet.test/*' => Http::response(['balance_after' => '98.00'], 200)]);
    [$operator, $game, $round] = directPlay();
    $player = Player::query()->where('external_player_id', 'p-1')->sole();
    $pending = fn (string $key) => Bet::factory()->create([
        'round_id' => $round->id, 'game_id' => $game->id, 'operator_id' => $operator->id, 'player_id' => $player->id,
        'status' => BetStatus::Pending, 'amount' => '2.00000000', 'idempotency_key' => $key, 'placed_at' => now()->subMinutes(5),
    ]);
    $taken = $pending('ps-taken-00000001');
    $unknown = $pending('ps-unknown-000001');
    $round->forceFill(['total_bet_amount' => '4.00000000'])->save();
    WalletTransaction::factory()->create(['operator_id' => $operator->id, 'player_id' => $player->id, 'bet_id' => $taken->id, 'type' => 'debit',
        'amount' => '2.00', 'idempotency_key' => 'bet:ps-taken-00000001', 'operator_callback_status' => WalletCallbackStatus::Completed]);

    Pest\Laravel\artisan('games:settle-stale-bets')->expectsOutputToContain('2 bet(s) handled')->assertSuccessful();

    expect($taken->fresh()->status)->toBe(BetStatus::Placed)
        ->and($unknown->fresh()->status)->toBe(BetStatus::RolledBack)
        ->and((string) $round->fresh()->total_bet_amount)->toBe('2.00000000');
    Http::assertSent(fn (Request $r): bool => ($r->data()['tx_id'] ?? null) === "rollback:{$unknown->id}"
        && $r['reference']['debit_tx_id'] === 'bet:ps-unknown-000001');

    // Its round is over by the time the next one is found: confirmed, it counts as lost.
    $late = $pending('ps-late-000000001');
    WalletTransaction::factory()->create(['operator_id' => $operator->id, 'player_id' => $player->id, 'bet_id' => $late->id, 'type' => 'debit',
        'amount' => '2.00', 'idempotency_key' => 'bet:ps-late-000000001', 'operator_callback_status' => WalletCallbackStatus::Completed]);
    $orchestrator = app(RoundOrchestrator::class);
    $orchestrator->crash($orchestrator->start($round->fresh()));

    Pest\Laravel\artisan('games:settle-stale-bets')->assertSuccessful();
    expect($late->fresh()->status)->toBe(BetStatus::Lost);
});

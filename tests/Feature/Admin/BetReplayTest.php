<?php

declare(strict_types=1);

use App\Domain\Game\Engines\Crash\CrashVerifier;
use App\Domain\Game\Engines\Dice\DiceEngine;
use App\Domain\Game\Engines\Slot\SlotEngine;
use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Enums\GameAccess;
use App\Domain\Game\Enums\RoundState;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Cashout;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameRound;
use App\Domain\Game\Services\BetReplay;
use App\Domain\Launch\Models\PlaySession;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\ProvablyFair\Models\PlayerSeed;
use App\Domain\ProvablyFair\Models\RngSeed;
use App\Domain\ProvablyFair\Services\RandomStream;
use App\Domain\Wallet\Enums\WalletCallbackStatus;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Filament\Resources\BetResource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/*
 * A settled bet, kept as text (its stored outcome), played back in its own game page and shown
 * in the panel with its fairness check, its money and the round in words.
 */

const REPLAY_SERVER_SEED = 'replay-server-seed-0001';

/** @return array{0: Operator, 1: Player, 2: PlayerSeed} */
function replayPlayer(): array
{
    $operator = Operator::factory()->create();
    $player = Player::factory()->create(['operator_id' => $operator->id, 'external_player_id' => 'p-77']);
    $seed = PlayerSeed::create([
        'operator_id' => $operator->id, 'player_id' => $player->id,
        'server_seed' => REPLAY_SERVER_SEED, 'server_seed_hash' => hash('sha256', REPLAY_SERVER_SEED),
        'client_seed' => 'player-chosen', 'nonce' => 9, 'active' => true,
    ]);

    return [$operator, $player, $seed];
}

/** A slot bet played exactly as the engine plays it, from known seeds, and settled. */
function replaySlotBet(string $mode = 'buy', int $nonce = 3): Bet
{
    [$operator, $player, $seed] = replayPlayer();
    $game = Game::factory()->create(['code' => 'sugar-orchard', 'slug' => 'sugar-orchard', 'type' => 'slot', 'name' => 'Sugar Orchard', 'access' => GameAccess::Listed,
        'rtp_target' => 0.965, 'house_edge' => 0.035, 'config' => ['model' => 'sugar-orchard', 'variant' => 'v1-9650', 'theme' => 'sugar-orchard']]);
    $engine = app(SlotEngine::class);
    $params = $engine->validateParams($game, ['mode' => $mode]);
    $result = $engine->play($game, $params, new RandomStream(REPLAY_SERVER_SEED, 'player-chosen', $nonce));
    $amount = bcmul('1.00', (string) $params['cost'], 8);
    $bet = Bet::factory()->create([
        'round_id' => null, 'game_id' => $game->id, 'operator_id' => $operator->id, 'player_id' => $player->id,
        'player_seed_id' => $seed->id, 'nonce' => $nonce, 'amount' => $amount, 'currency' => 'EUR',
        'params' => $params, 'outcome' => $result->outcome, 'multiplier' => $result->multiplier,
        'payout_amount' => $result->won ? bcmul($amount, $result->multiplier, 8) : '0',
        'status' => $result->won ? BetStatus::Won : BetStatus::Lost, 'settled_at' => now(),
    ]);
    WalletTransaction::create([
        'player_id' => $player->id, 'operator_id' => $operator->id, 'bet_id' => $bet->id, 'type' => WalletTransactionType::Debit,
        'amount' => $amount, 'currency' => 'EUR', 'operator_callback_status' => WalletCallbackStatus::Completed,
        'operator_response' => ['balance_after' => '400.00'], 'idempotency_key' => "bet:{$bet->id}",
    ]);

    return $bet;
}

function replayViewer(array $attributes = []): User
{
    return User::factory()->withRole($attributes['operator_id'] ?? null ? 'Operator Viewer' : 'Viewer')->create($attributes);
}

it('verifies a slot bet from its seeds, and flags one whose stored result was changed', function (): void {
    $bet = replaySlotBet();

    $check = app(BetReplay::class)->verify($bet);
    expect($check['state'])->toBe('verified')
        ->and(array_column($check['checks'], 'ok'))->each->toBeTrue()
        // The server seed isn't revealed: only its hash is shown.
        ->and($check['seeds']['server_seed'])->toBeNull()
        ->and($check['seeds']['server_seed_hash'])->toBe(hash('sha256', REPLAY_SERVER_SEED));

    $outcome = (array) $bet->outcome;
    $outcome['total_win_x'] = '9999.00';
    DB::table('bets')->where('id', $bet->id)->update(['outcome' => json_encode($outcome)]);

    expect(app(BetReplay::class)->verify($bet->fresh())['state'])->toBe('mismatch');
});

it('plays a settled bet back in its own game page, for signed-in users who may see it', function (): void {
    $bet = replaySlotBet();
    $url = route('filament.admin.replay.bet', ['bet' => $bet->id, 'autoplay' => 1]);

    get($url)->assertRedirect();

    actingAs(replayViewer());
    get($url)->assertOk()
        ->assertHeader('Content-Security-Policy', "frame-ancestors 'self'")
        ->assertSee('replay: {"id":'.$bet->id, false)
        ->assertSee('"autoplay":true', false)
        ->assertSee('"mode":"buy"', false)
        // The wallet reported 400.00 after the 100.00 stake (a bought spin is 100× the bet).
        ->assertSee('"balance_before":"500.00"', false)
        ->assertSee('class="replay-tag"', false)
        ->assertDontSee(REPLAY_SERVER_SEED);

    // An operator's staff: their own players' bets only.
    actingAs(replayViewer(['operator_id' => Operator::factory()->create()->id]));
    get($url)->assertNotFound();
    actingAs(replayViewer(['operator_id' => $bet->operator_id]));
    get($url)->assertOk();
});

it('shows the bet page: the result, the replay, the fairness check, the money and the round in words', function (): void {
    $bet = replaySlotBet();
    actingAs(replayViewer());

    get(BetResource::getUrl('view', ['record' => $bet]))->assertOk()
        ->assertSee('Sugar Orchard')
        ->assertSee('Bought free spins')
        ->assertSee('Play bet #'.$bet->id)
        ->assertSee('Verified')
        ->assertSee('Every grid and win')
        ->assertSee('Round record')
        ->assertSee('Bought spin')
        ->assertSee('Free spin 1 of')
        ->assertSee('free spins awarded')
        ->assertSee('Stored record (JSON)')
        ->assertSee('Debit')
        ->assertDontSee(REPLAY_SERVER_SEED);
});

it('verifies and replays a dice roll', function (): void {
    [$operator, $player, $seed] = replayPlayer();
    $game = Game::factory()->create(['code' => 'dice', 'slug' => 'dice', 'type' => 'dice', 'name' => 'Dice', 'rtp_target' => 0.99, 'house_edge' => 0.01,
        'config' => ['min_chance' => '0.01', 'max_chance' => '98.00']]);
    $params = app(DiceEngine::class)->validateParams($game, ['target' => '50.00', 'direction' => 'under']);
    $result = app(DiceEngine::class)->play($game, $params, new RandomStream(REPLAY_SERVER_SEED, 'player-chosen', 4));
    $bet = Bet::factory()->create([
        'round_id' => null, 'game_id' => $game->id, 'operator_id' => $operator->id, 'player_id' => $player->id,
        'player_seed_id' => $seed->id, 'nonce' => 4, 'amount' => '2.00', 'params' => $params, 'outcome' => $result->outcome,
        'multiplier' => $result->multiplier, 'payout_amount' => $result->won ? bcmul('2.00', $result->multiplier, 8) : '0',
        'status' => $result->won ? BetStatus::Won : BetStatus::Lost, 'settled_at' => now(),
    ]);

    expect(app(BetReplay::class)->verify($bet)['state'])->toBe('verified')
        ->and(app(BetReplay::class)->record($bet)[0]['steps'][1]['text'])->toStartWith('Rolled '.$result->outcome['roll']);

    actingAs(replayViewer());
    get(route('filament.admin.replay.bet', ['bet' => $bet->id]))->assertOk()
        ->assertSee('const REPLAY = {"id":'.$bet->id, false)
        ->assertSee('Replay the roll');
});

it('replays a crash bet through the game page, and never a round still in play', function (): void {
    [$operator, $player] = replayPlayer();
    $game = Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash', 'name' => 'DeepDive', 'rtp_target' => 0.97, 'house_edge' => 0.03]);
    $seed = RngSeed::factory()->create();
    // A round that reached at least 2×, so a cash-out at 1.50× is before the crash.
    $nonce = 1;
    while (($crashPoint = app(CrashVerifier::class)->verify($game, $seed->server_seed, 'house-client-seed', $nonce, [])['crash_point']) < 2) {
        $nonce++;
    }
    $round = GameRound::factory()->create([
        'game_id' => $game->id, 'server_seed_id' => $seed->id, 'client_seed' => 'house-client-seed', 'nonce' => $nonce,
        'crash_point' => $crashPoint, 'state' => RoundState::Settled, 'betting_opened_at' => now()->subSeconds(30),
        'started_at' => now()->subSeconds(20), 'crashed_at' => now()->subSeconds(5), 'settled_at' => now()->subSeconds(4),
    ]);
    $bet = Bet::factory()->create([
        'round_id' => $round->id, 'game_id' => $game->id, 'operator_id' => $operator->id, 'player_id' => $player->id,
        'amount' => '10.00', 'status' => BetStatus::Won, 'auto_cashout_at' => '1.50', 'multiplier' => '1.50', 'payout_amount' => '15.00', 'settled_at' => now(),
    ]);
    Cashout::factory()->create(['bet_id' => $bet->id, 'multiplier' => '1.50', 'payout_amount' => '15.00', 'is_auto' => true]);

    $check = app(BetReplay::class)->verify($bet);
    expect($check['state'])->toBe('verified')
        ->and(array_column($check['checks'], 'label'))->toBe(['Seeds', 'Crash point', 'Cash-out before the crash', 'Payout']);

    actingAs(replayViewer());
    get(route('filament.admin.replay.bet', ['bet' => $bet->id]))->assertOk()
        ->assertSee('window.CRASH_REPLAY', false)
        ->assertSee('id="replay-bar"', false)
        ->assertSee('"crash_point":'.json_encode((float) $crashPoint), false);
    get(BetResource::getUrl('view', ['record' => $bet]))->assertOk()
        ->assertSee('Auto cash-out at 1.50×')
        ->assertSee('Crashed at '.number_format($crashPoint, 2).'×');

    // A round still in play: its crash point must not leak, so there's nothing to replay.
    $running = GameRound::factory()->create(['game_id' => $game->id, 'state' => RoundState::Running, 'crash_point' => 87.65]);
    $live = Bet::factory()->create(['round_id' => $running->id, 'game_id' => $game->id, 'operator_id' => $operator->id, 'player_id' => $player->id, 'status' => BetStatus::Placed]);
    get(route('filament.admin.replay.bet', ['bet' => $live->id]))->assertNotFound();
    get(BetResource::getUrl('view', ['record' => $live]))->assertOk()
        ->assertSee('Nothing to replay yet')
        ->assertDontSee('87.65');
});

it('replays a bet in the language the player played in, or the one asked for', function (): void {
    $bet = replaySlotBet();
    actingAs(replayViewer());
    $url = route('filament.admin.replay.bet', ['bet' => $bet->id]);

    // No play session (relay play): English.
    expect(app(BetReplay::class)->language($bet))->toBe('en');
    get($url)->assertOk()->assertSee('<html lang="en">', false)->assertHeader('Content-Language', 'en');

    // The player had opened the game in Turkish before the bet: the replay starts in Turkish.
    // Opened a year before (created_at isn't mass-assigned: set it).
    PlaySession::create([
        'token_hash' => hash('sha256', 'ps_x'), 'operator_id' => $bet->operator_id, 'player_id' => $bet->player_id,
        'game_id' => $bet->game_id, 'lobby' => false, 'currency' => 'EUR', 'language' => 'tr', 'expires_at' => now()->addHour(),
    ])->forceFill(['created_at' => now()->subYear()])->save();
    expect(app(BetReplay::class)->language($bet))->toBe('tr');
    get($url)->assertOk()->assertSee('<html lang="tr">', false)->assertHeader('Content-Language', 'tr');
    get($url.'?lang=en')->assertOk()->assertSee('<html lang="en">', false);

    // The bet page offers the switch, starting on the player's language.
    get(BetResource::getUrl('view', ['record' => $bet]))->assertOk()
        ->assertSee('aria-label="Replay language"', false)
        ->assertSee("done: false, lang: 'tr'", false)
        ->assertSee("(the player's language)");
});

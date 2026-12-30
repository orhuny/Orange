<?php

declare(strict_types=1);

use App\Domain\Game\Enums\GameAccess;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Operator\Models\Operator;
use App\Domain\Operator\Models\Player;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Support\LoadTest\BetLoadFixture;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

use function Pest\Laravel\artisan;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    Cache::flush();
    Http::fake(['127.0.0.1:9/*' => Http::response(['balance_after' => '1000000.00'], 200)]);
});

function loadTestGames(): array
{
    $slot = Game::factory()->create([
        'code' => 'sugar-orchard', 'slug' => 'sugar-orchard', 'type' => 'slot', 'access' => GameAccess::Listed,
        'rtp_target' => 0.965, 'house_edge' => 0.035, 'config' => ['model' => 'sugar-orchard', 'variant' => 'v1-9650'],
    ]);
    $dice = Game::factory()->create([
        'code' => 'dice', 'slug' => 'dice', 'type' => 'dice', 'access' => GameAccess::Listed,
        'rtp_target' => 0.99, 'house_edge' => 0.01, 'config' => ['min_chance' => '0.01', 'max_chance' => '98.00'],
    ]);
    GameLimit::factory()->create(['game_id' => $slot->id, 'currency' => 'EUR', 'min_bet' => '0.20', 'max_bet' => '500', 'max_win' => '100000']);
    GameLimit::factory()->create(['game_id' => $dice->id, 'currency' => 'TRY', 'min_bet' => '1.00', 'max_bet' => '500', 'max_win' => '100000']);

    return [$slot, $dice];
}

it('plays as a temporary operator with a stand-in wallet, then deletes all it made and nothing else', function (): void {
    [$slot, $dice] = loadTestGames();
    $real = Operator::factory()->create();
    $realPlayer = Player::factory()->create(['operator_id' => $real->id]);
    OperatorGame::factory()->create(['operator_id' => $real->id, 'game_id' => $slot->id]);

    ['operator' => $operator, 'sessions' => $sessions] = BetLoadFixture::create([$slot, $dice], 2, 'http://127.0.0.1:9');

    expect($operator->slug)->toStartWith(BetLoadFixture::SLUG_PREFIX)
        ->and($sessions)->toHaveCount(4)
        ->and(collect($sessions)->pluck('code')->all())->toBe(['sugar-orchard', 'sugar-orchard', 'dice', 'dice'])
        ->and((float) $sessions[0]['amount'])->toBe(0.2)
        ->and((float) $sessions[2]['amount'])->toBe(1.0);

    foreach ($sessions as $i => $session) {
        postJson("/play-api/games/{$session['code']}/bets", ['amount' => $session['amount'], 'params' => $session['params']], [
            'Authorization' => "Bearer {$session['bearer']}", 'Idempotency-Key' => "loadtest-key-{$i}",
        ])->assertCreated();
    }
    Http::assertSent(fn ($request): bool => str_starts_with($request->url(), 'http://127.0.0.1:9/wallet/debit'));
    expect(Bet::query()->where('operator_id', $operator->id)->count())->toBe(4);

    $deleted = BetLoadFixture::cleanup();

    expect($deleted)->toMatchArray(['operators' => 1, 'bets' => 4])
        ->and(Operator::query()->whereKey($operator->id)->exists())->toBeFalse()
        ->and(Bet::query()->where('operator_id', $operator->id)->exists())->toBeFalse()
        ->and(WalletTransaction::query()->where('operator_id', $operator->id)->exists())->toBeFalse()
        ->and(Player::query()->where('operator_id', $operator->id)->exists())->toBeFalse()
        ->and(Operator::query()->whereKey($real->id)->exists())->toBeTrue()
        ->and(Player::query()->whereKey($realPlayer->id)->exists())->toBeTrue()
        ->and(OperatorGame::query()->where('operator_id', $real->id)->exists())->toBeTrue();
});

it('creates nothing when the start is not confirmed', function (): void {
    loadTestGames();

    artisan('loadtest:bets', ['--concurrency' => '2', '--bets' => '2'])
        ->expectsConfirmation('Start the load test?', 'no')
        ->assertSuccessful();

    expect(Operator::query()->where('slug', 'like', BetLoadFixture::SLUG_PREFIX.'%')->exists())->toBeFalse();
});

it('deletes what an interrupted test left behind', function (): void {
    [$slot] = loadTestGames();
    BetLoadFixture::create([$slot], 1, 'http://127.0.0.1:9');

    artisan('loadtest:bets', ['--cleanup' => true])
        ->expectsOutputToContain('Deleted the test data: 1 operator(s)')
        ->assertSuccessful();

    expect(Operator::query()->where('slug', 'like', BetLoadFixture::SLUG_PREFIX.'%')->exists())->toBeFalse();
});

it('refuses when there is no slot or dice game to bet on', function (): void {
    artisan('loadtest:bets', ['--yes' => true])->expectsOutputToContain('No active slot or dice game')->assertFailed();
});

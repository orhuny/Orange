<?php

declare(strict_types=1);

use App\Domain\Game\Engines\Slot\SlotEngine;
use App\Domain\Game\Engines\Slot\SlotModels;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Launch\Services\LaunchService;
use App\Domain\Launch\Services\PlaySessionService;
use App\Domain\Operator\Models\Operator;
use Database\Seeders\TridentOfPoseidonSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\seed;

/*
 * The figures players see (RTP, max win, prices, multipliers) come from the game's settings in the
 * panel, never from text: change a setting and the lobby and the game page follow.
 */

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('public');
});

/** @return array<string, array<string, mixed>> the lobby's tiles for an operator that plays every game directly, by code */
function lobbyTiles(Operator $operator): array
{
    foreach (Game::all() as $game) {
        OperatorGame::factory()->direct()->create(['operator_id' => $operator->id, 'game_id' => $game->id]);
    }
    $token = app(LaunchService::class)->issue($operator, null, 'p-1', 'EUR')->token;
    [, $bearer] = app(PlaySessionService::class)->exchange($token);

    return array_column((array) getJson('/play-api/lobby', ['Authorization' => "Bearer {$bearer}"])->assertOk()->json('games'), null, 'code');
}

it('shows a slot\'s RTP and max win as picked in the panel, in the lobby and in the game', function (): void {
    seed(TridentOfPoseidonSeeder::class);
    $game = Game::query()->where('code', 'trident-of-poseidon')->sole();

    // The panel: another RTP variant and max win. The RTP target follows them (SlotConfigForm).
    $model = SlotModels::get('trident-of-poseidon');
    $rtp = $model->maxWinChoices($model->variants['v1-9550'])[10_000 * 100];
    $game->forceFill(['rtp_target' => (float) $rtp, 'house_edge' => (float) bcsub('1', $rtp, 4)]);
    /** @var array<string, mixed> $config */
    $config = ['variant' => 'v1-9550', 'max_win_x' => 10_000] + (array) $game->config;
    $game->setAttribute('config', app(SlotEngine::class)->validateConfig($game, $config));
    $game->save();

    $tile = lobbyTiles(Operator::factory()->create())['trident-of-poseidon'];
    expect($tile['rtp'])->toBe($rtp)
        ->and($tile['max_multiplier'])->toBe('10000.0000');

    get('/games/slot?game=trident-of-poseidon')->assertOk()
        // The info's RTP and max win, and the "WIN UP TO" plaque, read these.
        ->assertSee('"rtp":"'.$rtp.'"', false)
        ->assertSee('"max_win":"10000.00"', false)
        // The multipliers the words quote, from the game's tables, not from the text.
        ->assertSee('"ranges":{"multipliers":[2,500],"base_multipliers":[2,100],"buy_scatters":[4,6]}', false)
        ->assertSee('Stake +25%');
});

it('shows the crash and dice RTPs as set in the panel in the lobby', function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash', 'rtp_target' => 0.96, 'house_edge' => 0.04]);
    Game::factory()->create(['code' => 'dice', 'slug' => 'dice', 'type' => 'dice', 'rtp_target' => 0.98, 'house_edge' => 0.02,
        'config' => ['min_chance' => '0.01', 'max_chance' => '98.00']]);

    $tiles = lobbyTiles(Operator::factory()->create());

    expect($tiles['crash']['rtp'])->toBe('0.9600')
        ->and($tiles['dice']['rtp'])->toBe('0.9800')
        // Dice's top payout: its RTP over its smallest chance (98 / 0.01).
        ->and($tiles['dice']['max_multiplier'])->toBe('9800.0000');
    get('/crash?game=crash')->assertOk()->assertSee('const RTP = "0.9600"', false);
    get('/games/dice?game=dice')->assertOk()->assertSee('const RTP = "0.9800"', false);
});

it('quotes no figure in a theme\'s words that the game\'s tables or settings set', function (): void {
    foreach (glob(resource_path('views/games/slot/themes/*/theme.php')) ?: [] as $file) {
        $source = (string) file_get_contents($file);
        preg_match("/'text' => \\[(.*?)\\n    \\],/s", $source, $text);
        // Multipliers, grid sizes and line counts are {placeholders} (slot-game.js fill).
        expect($text[1] ?? '')->not->toMatch('/\d+×|×\d+|\d+-reel|\d+-row|\d+ fixed paylines/', basename(dirname($file)));
    }
});

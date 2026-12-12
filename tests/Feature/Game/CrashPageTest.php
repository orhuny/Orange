<?php

declare(strict_types=1);

use App\Domain\Game\Enums\RoundState;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameRound;

use function Pest\Laravel\get;

it('offers the rules, with the RTP of the game being played', function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash', 'rtp_target' => 0.97, 'house_edge' => 0.03]);
    Game::factory()->create(['code' => 'crash-hi', 'slug' => 'crash-hi', 'type' => 'crash', 'rtp_target' => 0.99, 'house_edge' => 0.01]);

    get('/crash')->assertOk()
        ->assertSee('id="rules-btn"', false)
        ->assertSee('const RTP = "0.9700"', false)
        ->assertDontSee('id="mgi"', false); // games open with their own intro only; the lobby has Majestic's
    get('/crash?game=crash-hi')->assertOk()->assertSee('const RTP = "0.9900"', false);
    get('/crash?game=nope')->assertOk()->assertSee('const RTP = "0.9700"', false);
});

it('plays each crash game on its own rounds, channel and saved state', function (): void {
    $crash = Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash', 'name' => 'Orange Crash']);
    $duck = Game::factory()->create(['code' => 'lucky-duck', 'slug' => 'lucky-duck', 'type' => 'crash', 'name' => 'Lucky Duck', 'config' => ['scene' => 'marsh']]);

    $crashed = fn (Game $game, string $point) => GameRound::factory()->create(['game_id' => $game->id, 'state' => RoundState::Settled, 'crash_point' => $point]);
    $crashOver = $crashed($crash, '2.50');
    $duckOver = $crashed($duck, '7.25');
    $duckLive = GameRound::factory()->create(['game_id' => $duck->id, 'state' => RoundState::Running, 'crash_point' => '99.00']);

    get('/crash?game=lucky-duck')->assertOk()
        ->assertViewHas('scene', 'marsh')
        ->assertViewHas('roundChannel', 'game.lucky-duck')
        ->assertViewHas('recentCrashes', [['round_uuid' => $duckOver->round_uuid, 'crash_point' => 7.25]])
        ->assertViewHas('liveRounds', ['current' => $duckLive->round_uuid, 'previous' => $duckOver->round_uuid])
        ->assertSee('Lucky Duck</title>', false)
        ->assertSee('window.Echo.channel("game.lucky-duck")', false)
        ->assertSee('"orange.embed.slots.lucky-duck"', false)
        ->assertSee('"orange.ui.theme.lucky-duck"', false)
        ->assertDontSee('window.Echo.channel("crash")', false);

    // The original game keeps its keys, so its players' saved state stays.
    get('/crash')->assertOk()
        ->assertViewHas('scene', 'dive')
        ->assertViewHas('roundChannel', 'game.crash')
        ->assertViewHas('recentCrashes', [['round_uuid' => $crashOver->round_uuid, 'crash_point' => 2.5]])
        ->assertViewHas('liveRounds', ['current' => null, 'previous' => $crashOver->round_uuid])
        ->assertSee('Deep Dive — Orange Crash</title>', false)
        ->assertSee('"orange.embed.slots"', false);
});

it('draws each crash game in its own scene', function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash']);
    Game::factory()->create(['code' => 'lucky-duck', 'slug' => 'lucky-duck', 'type' => 'crash', 'name' => 'Lucky Duck', 'config' => ['scene' => 'marsh']]);

    // Lucky Duck: the marsh, its art, its words and its rules; none of the dive.
    get('/crash?game=lucky-duck')->assertOk()
        ->assertSee('class="scene marsh"', false)
        ->assertSee('images/lucky-duck/duck-fly.webp', false)
        ->assertSee('images/lucky-duck/fox-boat.webp', false)
        ->assertSee('const TEXT = {"round":"flight"', false)
        ->assertSee('<span>Bang!</span>', false)
        ->assertSee('data-theme', false)
        ->assertDontSee('class="sub-wrap', false)
        ->assertDontSee('id="depth-meter"', false)
        ->assertDontSee('id="theme-btn"', false) // one skin: no skin button
        ->assertSee('<img class="rt-logo" src="'.asset('images/lucky-duck/logo.webp'), false); // its logo between rounds

    // The dive: the sub, the depth meter and the skin button; none of the marsh.
    get('/crash')->assertOk()
        ->assertSee('class="sub-wrap', false)
        ->assertSee('id="depth-meter"', false)
        ->assertSee('id="theme-btn"', false)
        ->assertSee('<span>Hull breach</span>', false)
        ->assertSee('<div class="rt-word" data-text="DeepDive">DeepDive</div>', false) // no logo art: its name in letters
        ->assertDontSee('class="scene marsh"', false)
        ->assertDontSee('images/lucky-duck/', false);
});

it("draws Jackpot Reef's start screen and trench walls from the built art", function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash']);
    $art = json_decode((string) file_get_contents(public_path('images/deep-dive/trench.json')), true);

    // Every picture trench.json names is built: both cliffs of both takes of each zone, the
    // joins between tiles, and the start screen for each orientation.
    $bodies = array_merge(...array_map(fn (array $takes): array => array_merge(...array_map('array_values', $takes)), $art['bodies']));
    $files = [...$bodies, ...array_values($art['joins']), $art['start']['portrait']['file'], $art['start']['landscape']['file']];
    expect($art['zones'])->toBe(['reef', 'twilight', 'midnight', 'abyss'])
        ->and($files)->toHaveCount(20)
        // A join for each tile that can follow another: the zone's other take, or take a of a deeper zone.
        ->and($art['order'])->toHaveCount(20);
    foreach ($files as $file) {
        expect(public_path('images/deep-dive/'.$file))->toBeFile();
    }

    get('/crash')->assertOk()
        ->assertSee('.trench-start', false)
        ->assertSee('images/deep-dive/'.$art['start']['portrait']['file'], false)
        ->assertSee('images/deep-dive/'.$art['joins']['left'], false)
        ->assertSee('wall-jackpot-abyss-b-right.webp', false)
        ->assertDontSee('wall-jackpot-left.webp', false); // the old looping walls are gone
});

it("puts every one of the game's buttons in plain sight, the way back to the lobby first", function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash']);

    $page = get('/crash')->assertOk()
        // No menu to find them in: each its own button, in one row.
        ->assertDontSee('id="menu-btn"', false)
        ->assertDontSee('id="game-menu"', false)
        ->assertSeeInOrder(['id="tools"', 'id="bets-btn"', 'id="rules-btn"', 'id="audio-btn"', 'id="fs-btn"'], false)
        // The lobby's button says what it is, in words beside its house (shown when a lobby opened the game).
        ->assertSeeInOrder(['id="home-btn" class="op-lobby"', '<span class="op-lobby-text" aria-hidden="true">Lobby</span>'], false)
        ->getContent();

    // A card per bet, each with its Bet and Auto tabs, quick amounts and the one big button.
    expect(substr_count($page, 'class="op-slot"'))->toBe(2)
        ->and(substr_count($page, 'role="tab" data-tab="bet"'))->toBe(2)
        ->and(substr_count($page, 'role="tab" data-tab="auto"'))->toBe(2)
        ->and(substr_count($page, 'class="op-chip"'))->toBe(8)
        ->and(substr_count($page, 'class="op-act op-bet-btn"'))->toBe(2);

    // In Turkish too.
    get('/crash?lang=tr')->assertOk()
        ->assertSee('<span class="op-lobby-text" aria-hidden="true">Lobi</span>', false)
        ->assertSee('title="Lobiye dön"', false);
});

it("gives each of the dive's skins its recorded sound, and the player for it", function (): void {
    Game::factory()->create(['code' => 'crash', 'slug' => 'crash', 'type' => 'crash']);
    $page = get('/crash')->assertOk()
        ->assertSee('js/orange/sound-files.js', false)
        ->assertSee('sound-jackpot.js', false)
        ->assertSee('sound-gothic.js', false)
        ->getContent();

    foreach (['burton' => 'deep-dive/gothic-nightmare', 'jackpot' => 'deep-dive/jackpot-reef'] as $skin => $folder) {
        $manifest = json_decode((string) file_get_contents(public_path("audio/{$folder}/audio.json")), true);
        expect($page)->toContain('"'.$skin.'":{"cues":');
        foreach ($manifest['cues'] as $takes) {
            foreach ($takes as $take) {
                expect($page)->toContain(str_replace('/', '\/', "audio/{$folder}/{$take['file']}").'?v=');
            }
        }
    }
    // The Jackpot band has a loop per depth; the crash's boom is timed by its loudest moment.
    $jackpot = json_decode((string) file_get_contents(public_path('audio/deep-dive/jackpot-reef/audio.json')), true)['cues'];
    expect($jackpot)->toHaveKeys(['tick', 'bet', 'start', 'win', 'loss', 'crash', 'bed', 'music-0', 'music-1', 'music-2', 'music-3'])
        ->and($jackpot['crash'][0])->toHaveKey('peak');
})->skip(fn (): bool => ! is_file(public_path('audio/deep-dive/jackpot-reef/audio.json')), "Deep Dive's sound is not built.");

it('gives Lucky Duck its recorded sound, and none of the dive', function (): void {
    Game::factory()->create(['code' => 'lucky-duck', 'slug' => 'lucky-duck', 'type' => 'crash', 'name' => 'Lucky Duck', 'config' => ['scene' => 'marsh']]);

    get('/crash?game=lucky-duck')->assertOk()
        ->assertSee('sound-marsh.js', false)
        ->assertSee('js/orange/sound-files.js', false)
        ->assertSee('const AUDIO = {"luckyduck":{"cues":', false)
        ->assertSee('audio\/lucky-duck\/crash.mp3?v=', false)
        ->assertSee('audio\/lucky-duck\/shot-2.mp3?v=', false)
        ->assertDontSee('deep-dive', false);
})->skip(fn (): bool => ! is_file(public_path('audio/lucky-duck/audio.json')), "Lucky Duck's sound is not built.");

it('shows only the sea life switched on in config', function (): void {
    config()->set('crash.sea_life', ['fish' => false, 'creatures' => false, 'octopi' => false, 'jellyfish' => false]);

    get('/crash')->assertOk()
        ->assertDontSee('class="fishes"', false)
        ->assertDontSee('class="creature ', false)
        ->assertDontSee('class="jelly"', false);

    config()->set('crash.sea_life', ['fish' => true, 'creatures' => false, 'octopi' => true, 'jellyfish' => true]);

    get('/crash')->assertOk()
        ->assertSee('class="fishes"', false)
        ->assertDontSee('class="creature whale', false)
        ->assertSee('class="creature octopus', false)
        ->assertSee('class="jelly"', false);
});

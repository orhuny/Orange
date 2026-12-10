<?php

declare(strict_types=1);

use App\Domain\Game\Enums\GameAccess;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameCategory;
use App\Domain\Game\Models\GameLimit;
use App\Domain\Game\Models\OperatorGame;
use App\Domain\Game\Services\GameCatalogue;
use App\Domain\Launch\Services\LaunchService;
use App\Domain\Launch\Services\PlaySessionService;
use App\Domain\Operator\Models\Operator;
use App\Support\PlayerLanguage;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

beforeEach(fn () => Cache::flush());

/** A direct-play dice game for $operator, with a description in English and Turkish. */
function languageGame(Operator $operator): Game
{
    $game = Game::factory()->create([
        'code' => 'dice', 'slug' => 'dice', 'type' => 'dice', 'name' => 'Dice', 'access' => GameAccess::Listed,
        'rtp_target' => 0.99, 'house_edge' => 0.01, 'config' => ['min_chance' => '0.01', 'max_chance' => '98.00'],
        'category_id' => GameCategory::query()->where('slug', 'originals')->value('id'),
        'description' => 'Pick a number.', 'description_translations' => ['tr' => 'Bir sayı seçin.'],
    ]);
    OperatorGame::factory()->direct()->create(['operator_id' => $operator->id, 'game_id' => $game->id]);
    GameLimit::factory()->create(['game_id' => $game->id, 'currency' => 'EUR', 'min_bet' => '0.10', 'max_bet' => '100', 'max_win' => '1000']);

    return $game;
}

it('understands the language codes operators send, and only offers the ones it has', function (mixed $sent, ?string $code): void {
    expect(PlayerLanguage::normalize($sent))->toBe($code);
})->with([
    ['tr', 'tr'], ['TR', 'tr'], ['tr-TR', 'tr'], ['tr_TR', 'tr'], ['tur', 'tr'], [' tr ', 'tr'],
    ['en', 'en'], ['en-GB', 'en'], ['eng', 'en'],
    ['de', null], ['', null], [null, null], [42, null], ['xx-tr', null],
]);

it('plays in the launch\'s language, else the operator\'s default, else English', function (?string $launch, array $config, string $plays): void {
    $operator = Operator::factory()->create(['config' => $config]);
    $token = app(LaunchService::class)->issue($operator, null, 'p-1', 'EUR', $launch)->token;

    [$session] = app(PlaySessionService::class)->exchange($token);

    expect($session->language)->toBe($plays);
})->with([
    'the launch\'s' => ['tr-TR', ['language' => 'en'], 'tr'],
    'the operator\'s, without one' => [null, ['language' => 'tr'], 'tr'],
    'the operator\'s, for one not offered' => ['de', ['language' => 'TR'], 'tr'],
    'English, with neither' => [null, [], 'en'],
    'English, with neither offered' => ['de', ['language' => 'fr'], 'en'],
]);

it('opens a game in the session\'s language and keeps it for the frame and a reload', function (): void {
    $operator = Operator::factory()->create();
    $game = languageGame($operator);
    $token = app(LaunchService::class)->issue($operator, $game, 'p-1', 'EUR', 'tr')->token;

    get("/play/dice?token={$token}")
        ->assertOk()
        ->assertHeader('Content-Language', 'tr')
        ->assertSee('<html lang="tr">', false)
        ->assertSee('games\/dice?game=dice\u0026lang=tr', false)
        ->assertSee('language: "tr"', false);

    // A reload comes back without the token, with ?lang= the page kept on its address.
    get('/play/dice?lang=tr')->assertOk()->assertSee('<html lang="tr">', false)
        ->assertSee('games\/dice?game=dice\u0026lang=tr', false);
    get('/play/dice')->assertOk()->assertSee('<html lang="en">', false);
});

it('shows a game page in the language of its address, English without one', function (): void {
    languageGame(Operator::factory()->create());

    $turkish = get('/games/dice?game=dice&lang=tr')->assertOk()->assertHeader('Content-Language', 'tr');
    $turkish->assertSee('<html lang="tr">', false)->assertSee('"locale":"tr"', false);

    $english = get('/games/dice?game=dice')->assertOk()->assertHeader('Content-Language', 'en');
    $english->assertSee('<html lang="en">', false)->assertSee('window.ORANGE_I18N = {"locale":"en","strings":{}}', false);

    // A language not offered is English, not an error.
    get('/games/dice?game=dice&lang=de')->assertOk()->assertSee('<html lang="en">', false);
});

it('gives the lobby its words, descriptions and game links in the player\'s language', function (): void {
    $operator = Operator::factory()->create(['config' => ['language' => 'tr']]);
    languageGame($operator);
    $token = app(LaunchService::class)->issue($operator, null, 'p-1', 'EUR')->token;

    get("/lobby?token={$token}")->assertOk()->assertSee('<html lang="tr">', false);
    [$session, $bearer] = app(PlaySessionService::class)->exchange(app(LaunchService::class)->issue($operator, null, 'p-1', 'EUR')->token);

    getJson('/play-api/lobby', ['Authorization' => "Bearer {$bearer}"])
        ->assertOk()
        ->assertJsonPath('games.0.description', 'Bir sayı seçin.')
        ->assertJsonPath('games.0.frame_url', url('/games/dice').'?game=dice&lang=tr')
        ->assertJsonPath('categories.0.name', __('Originals', [], 'tr'));
    expect($session->language)->toBe('tr')->and(__('Originals', [], 'tr'))->not->toBe('Originals');

    // Without a Turkish description, the English one.
    Game::query()->where('code', 'dice')->update(['description_translations' => null]);
    getJson('/play-api/lobby', ['Authorization' => "Bearer {$bearer}"])->assertJsonPath('games.0.description', 'Pick a number.');
});

it('gives operators the description in every language it is written in', function (): void {
    $operator = Operator::factory()->create();
    languageGame($operator);

    $entry = collect(app(GameCatalogue::class)->forOperator($operator))->firstWhere('code', 'dice');

    expect($entry['description'])->toBe('Pick a number.')
        ->and((array) $entry['descriptions'])->toBe(['en' => 'Pick a number.', 'tr' => 'Bir sayı seçin.']);
});

it('keeps every translation true to its English: placeholders, tags and no empty words', function (): void {
    $files = glob(lang_path('ui/*/*.json')) ?: [];
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $words = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        expect($words)->toBeArray();
        foreach ($words as $english => $translated) {
            $where = basename(dirname($file)).'/'.basename($file).': '.$english;
            expect($translated)->toBeString($where);
            expect(trim((string) $translated))->not->toBe('', $where);

            // The same :placeholders (Laravel's and the page's __()), {placeholders} (slot rules) and HTML tags.
            foreach (['/:([A-Za-z_][A-Za-z0-9_]*)/', '/\{([A-Za-z][A-Za-z0-9_]*)\}/', '/<\/?([a-z][a-z0-9]*)\b/i'] as $pattern) {
                preg_match_all($pattern, $english, $a);
                preg_match_all($pattern, (string) $translated, $b);
                $sorted = fn (array $list): array => array_values(collect($list)->map(fn (string $s): string => strtolower($s))->sort()->all());
                expect($sorted($b[1]))->toBe($sorted($a[1]), $where);
            }
        }
    }
});

it('says the same English the same way on every page', function (): void {
    // Blade and the themes see every area at once (the later area wins), so a text translated
    // two ways would show the wrong one somewhere.
    $seen = [];
    foreach (glob(lang_path('ui/*/*.json')) ?: [] as $file) {
        $language = basename($file, '.json');
        foreach (json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR) as $english => $translated) {
            $first = $seen[$language][$english] ??= [$translated, basename(dirname($file))];
            expect($translated)->toBe($first[0], "{$english}: ".basename(dirname($file))." vs {$first[1]}");
        }
    }
});

it('offers every language it has words for', function (): void {
    $languages = collect(glob(lang_path('ui/*/*.json')) ?: [])->map(fn (string $file): string => basename($file, '.json'))->unique()->values()->all();

    foreach ($languages as $language) {
        expect(PlayerLanguage::supported())->toHaveKey($language);
    }
    expect(PlayerLanguage::supported())->toHaveKeys(['en', 'tr'])->and(PlayerLanguage::default())->toBe('en');
});

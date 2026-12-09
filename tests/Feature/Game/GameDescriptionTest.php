<?php

declare(strict_types=1);

use App\Domain\Game\Models\Game;
use Database\Seeders\GameDescriptions;
use Database\Seeders\TridentOfPoseidonSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\seed;

/** @return array<string, string> the starting copy, by game code */
function startingCopy(): array
{
    return require database_path('data/game-descriptions.php');
}

it('has starting copy for every game the platform ships, written to the house rules', function (): void {
    $copy = startingCopy();

    expect(array_keys($copy))->toEqualCanonicalizing(['crash', 'lucky-duck', 'dice', 'sugar-orchard', 'trident-of-poseidon', 'stones-of-the-titan', 'tutti-frutti']);
    foreach ($copy as $code => $text) {
        $paragraphs = explode("\n\n", $text);
        // A teaser the lobby can show on its own, then the features.
        expect($paragraphs)->toHaveCount(2, $code)
            ->and(mb_strlen($paragraphs[0]))->toBeGreaterThan(150)->toBeLessThan(480)
            // It fits the admin panel's field.
            ->and(mb_strlen($text))->toBeLessThanOrEqual(2000)
            // RTP and max win differ per variant and cap (the lobby shows the live ones); no
            // certification or licence claims before certification.
            ->and($text)->not->toMatch('/\bRTP\b|return to player|max(imum)? win|certif|licen[cs]/i')
            // Nor a figure a panel setting changes (a win chance, an RTP, a payout).
            ->and($text)->not->toMatch('/\d%|house edge|\d,\d{3}×/i');
    }
});

it('fills in the starting copy for the games that exist when the column is added', function (): void {
    $migration = require database_path('migrations/2026_12_09_100000_add_description_to_games.php');
    $migration->down();
    $crash = Game::factory()->create(['code' => 'crash', 'slug' => 'crash']);
    $other = Game::factory()->create(['code' => 'made-in-the-panel', 'slug' => 'made-in-the-panel']);

    $migration->up();

    expect(DB::table('games')->where('id', $crash->id)->value('description'))->toBe(startingCopy()['crash'])
        ->and(DB::table('games')->where('id', $other->id)->value('description'))->toBeNull();
});

it('gives a seeded game its starting copy', function (): void {
    Storage::fake('public');

    seed(TridentOfPoseidonSeeder::class);

    expect(Game::query()->where('code', 'trident-of-poseidon')->value('description'))
        ->toBe(GameDescriptions::for('trident-of-poseidon'))
        ->toStartWith('Descend beneath the waves');
});

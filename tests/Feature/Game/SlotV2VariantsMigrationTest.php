<?php

declare(strict_types=1);

use App\Domain\Game\Engines\Slot\Models\StonesOfTheTitan;
use App\Domain\Game\Engines\Slot\Models\TridentOfPoseidon;
use App\Domain\Game\Models\Game;
use Illuminate\Support\Facades\DB;

/** Games get their config through the engine on save; these rows are written as an older release left them. */
function v2MigrationRow(string $code, array $config, string $rtp): int
{
    $game = Game::factory()->create(['code' => $code, 'slug' => $code, 'type' => 'slot', 'rtp_target' => 0.965, 'house_edge' => 0.035,
        'config' => ['model' => 'sugar-orchard', 'variant' => 'v1-9650']]);
    DB::table('games')->where('id', $game->id)->update(['config' => json_encode($config), 'rtp_target' => $rtp, 'house_edge' => bcsub('1', $rtp, 4)]);

    return $game->id;
}

it('moves every Trident and Titan game on a v1 variant to its v2 twin, keeping its max win, and leaves other slots alone', function (): void {
    $model = TridentOfPoseidon::model();
    $capped = v2MigrationRow('trident-10k', ['model' => 'trident-of-poseidon', 'variant' => 'v1-9550', 'max_win_x' => 10000, 'theme' => 'trident-of-poseidon'], '0.9558');
    $plain = v2MigrationRow('trident', ['model' => 'trident-of-poseidon', 'variant' => 'v1-9650', 'max_win_x' => 5000, 'theme' => 'trident-of-poseidon'], '0.9650');
    $titan = v2MigrationRow('titan', ['model' => 'stones-of-the-titan', 'variant' => 'v1-9450', 'max_win_x' => 2000, 'theme' => 'stones-of-the-titan'], '0.9248');
    $orchard = v2MigrationRow('orchard', ['model' => 'sugar-orchard', 'variant' => 'v1-9450', 'max_win_x' => 5000, 'theme' => 'sugar-orchard'], '0.9450');

    $migration = require database_path('migrations/2026_12_17_100000_move_trident_and_titan_games_to_v2_variants.php');
    $migration->up();

    expect(Game::query()->find($capped)->config)->toMatchArray(['variant' => 'v2-9550', 'max_win_x' => 10000])
        ->and(Game::query()->find($capped)->rtp_target)->toEqual($model->rtp($model->variant('v2-9550'), 1_000_000))
        ->and(Game::query()->find($plain)->config)->toMatchArray(['variant' => 'v2-9650', 'max_win_x' => 5000])
        ->and(Game::query()->find($plain)->rtp_target)->toEqual('0.9650')
        ->and(Game::query()->find($plain)->house_edge)->toEqual('0.0350')
        ->and(Game::query()->find($titan)->config)->toMatchArray(['variant' => 'v2-9450', 'max_win_x' => 2000])
        ->and(Game::query()->find($titan)->rtp_target)->toEqual(StonesOfTheTitan::model()->rtp(StonesOfTheTitan::model()->variant('v2-9450'), 200_000))
        ->and(Game::query()->find($orchard)->config)->toMatchArray(['model' => 'sugar-orchard', 'variant' => 'v1-9450']);

    $migration->down();

    expect(Game::query()->find($capped)->config)->toMatchArray(['variant' => 'v1-9550', 'max_win_x' => 10000])
        ->and(Game::query()->find($titan)->config)->toMatchArray(['variant' => 'v1-9450', 'max_win_x' => 2000])
        ->and(Game::query()->find($titan)->rtp_target)->toEqual('0.9248')
        ->and(Game::query()->find($orchard)->config)->toMatchArray(['model' => 'sugar-orchard', 'variant' => 'v1-9450']);
});

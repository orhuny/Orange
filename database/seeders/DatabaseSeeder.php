<?php

namespace Database\Seeders;

use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameCategory;
use App\Domain\Game\Models\GameLimit;
use App\Models\User;
use App\Support\AccessControl;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        AccessControl::sync();

        User::updateOrCreate(
            ['email' => 'admin@orange.local'],
            [
                'name' => 'Orange Admin',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
                'is_active' => true,
            ],
        )->assignRole(AccessControl::SUPER_ADMIN);

        $crash = Game::updateOrCreate(
            ['code' => 'crash'],
            [
                'type' => 'crash',
                'slug' => 'crash',
                'access' => 'all',
                'category_id' => GameCategory::query()->where('slug', 'crash')->value('id'),
                'name' => 'Orange Crash',
                'version' => 1,
                'rtp_target' => 0.97,
                'house_edge' => 0.03,
                'config' => ['growth_rate' => 0.06, 'max_bet' => 1000, 'max_win' => 100000],
                'status' => 'active',
            ],
        );
        $this->describe($crash);

        // Dice: open only to operators it is enabled for. The EUR limits are placeholders
        // until the real per-currency limits are decided (docs/multi-game-plan.md §13).
        $dice = Game::updateOrCreate(
            ['code' => 'dice'],
            [
                'type' => 'dice',
                'slug' => 'dice',
                'access' => 'listed',
                'category_id' => GameCategory::query()->where('slug', 'originals')->value('id'),
                'name' => 'Dice',
                'version' => 1,
                'rtp_target' => 0.99,
                'house_edge' => 0.01,
                'config' => ['min_chance' => '0.01', 'max_chance' => '98.00'],
                'status' => 'active',
            ],
        );
        $this->describe($dice);
        GameLimit::updateOrCreate(
            ['game_id' => $dice->id, 'currency' => 'EUR'],
            ['min_bet' => '0.10', 'max_bet' => '100.00', 'max_win' => '10000.00'],
        );

        // Sugar Orchard, the first slot: open only to operators it is enabled for. The stake of a
        // bought feature is 100× the bet, and the limits apply to the stake, hence the high
        // max bet. Placeholder EUR limits, like Dice's.
        $slots = GameCategory::query()->updateOrCreate(['slug' => 'slots'], ['name' => 'Slots', 'sort_order' => 30]);
        $orchard = Game::updateOrCreate(
            ['code' => 'sugar-orchard'],
            [
                'type' => 'slot',
                'slug' => 'sugar-orchard',
                'access' => 'listed',
                'category_id' => $slots->id,
                'name' => 'Sugar Orchard',
                'version' => 1,
                'rtp_target' => 0.965,
                'house_edge' => 0.035,
                'config' => ['model' => 'sugar-orchard', 'variant' => 'v1-9650', 'theme' => 'sugar-orchard'],
                'status' => 'active',
            ],
        );
        $this->describe($orchard);
        GameLimit::updateOrCreate(
            ['game_id' => $orchard->id, 'currency' => 'EUR'],
            ['min_bet' => '0.20', 'max_bet' => '500.00', 'max_win' => '100000.00'],
        );

        if (app()->environment(['local', 'testing'])) {
            // Trident of Poseidon, the second slot (its own seeder, also run on its own elsewhere).
            $this->call(TridentOfPoseidonSeeder::class);
            // Stones of the Titan, the third slot (likewise).
            $this->call(StonesOfTheTitanSeeder::class);

            // Lucky Duck: a second crash game (its own rounds) in the marsh scene. Local only:
            // in production it is created in the admin panel (docs/adding-a-game.md §5).
            // Enable it for an operator there, with play mode "direct", to see it in the lobby.
            $luckyDuck = Game::updateOrCreate(
                ['code' => 'lucky-duck'],
                [
                    'type' => 'crash',
                    'slug' => 'lucky-duck',
                    'access' => 'listed',
                    'category_id' => GameCategory::query()->where('slug', 'crash')->value('id'),
                    'name' => 'Lucky Duck',
                    'version' => 1,
                    'rtp_target' => 0.97,
                    'house_edge' => 0.03,
                    'config' => ['scene' => 'marsh'],
                    'status' => 'active',
                ],
            );
            $this->describe($luckyDuck);

            $this->call(ConsumerOperatorSeeder::class);
        }
    }

    /**
     * Gives a game its starting description, in every language, unless it already has one (edits
     * made in the panel stay).
     */
    private function describe(Game $game): void
    {
        if ($game->description === null) {
            $game->update(['description' => GameDescriptions::for($game->code)]);
        }
        $translations = (array) $game->getAttribute('description_translations');
        $merged = $translations + GameDescriptions::translations($game->code);
        if ($merged !== $translations) {
            $game->update(['description_translations' => $merged]);
        }
    }
}

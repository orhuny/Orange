<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dice's starting description quoted figures its panel settings change (a 98% and a 0.01% win
 * chance, a 9,900× payout, "one of the lowest house edges": its min and max chance and its RTP).
 * The new starting copy has none.
 * Only a description still word for word the old starting copy is replaced; one edited in the
 * panel is left as it is.
 */
return new class extends Migration
{
    private const OLD = "Dice is the purest test of nerve in the collection: pick a number, choose Under or Over, and roll. Every roll lands on a number from 0.00 to 99.99, and you set your own odds, from a near-certain 98% chance to a 0.01% long shot that pays up to 9,900× the stake. The multiplier updates the moment you move the target, so you know exactly what a win pays before you roll.\n\n"
        .'Each roll is settled instantly, with no reels and no waiting, at one of the lowest house edges in the casino. Every result is drawn from your own seed pair and can be verified independently once the seed is revealed.';

    public function up(): void
    {
        $file = database_path('data/game-descriptions.php');
        /** @var array<string, string> $copy */
        $copy = is_file($file) ? require $file : [];
        if (isset($copy['dice'])) {
            DB::table('games')->where('code', 'dice')->where('description', self::OLD)->update(['description' => $copy['dice']]);
        }
    }

    public function down(): void
    {
        // The old copy quoted figures that may no longer be true: nothing to put back.
    }
};

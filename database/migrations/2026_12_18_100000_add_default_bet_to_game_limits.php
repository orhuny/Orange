<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The stake a game starts at, per currency: the game's own, and an operator's (which wins).
 * Null: the game's own start (GameLimits keeps either inside the player's limits).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['game_limits', 'operator_game_limits'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->decimal('default_bet', 18, 8)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['game_limits', 'operator_game_limits'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('default_bet');
            });
        }
    }
};

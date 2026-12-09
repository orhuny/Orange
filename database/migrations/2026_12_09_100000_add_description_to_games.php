<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The catalogue description of a game: shown in the lobby and returned by GET /v1/games. Games that
 * already exist get the starting copy for their code (database/data/game-descriptions.php). A
 * description that is already set is never overwritten, and a game without starting copy stays
 * empty until it is written in the admin panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });

        $file = database_path('data/game-descriptions.php');
        /** @var array<string, string> $copy */
        $copy = is_file($file) ? require $file : [];
        foreach ($copy as $code => $text) {
            DB::table('games')->where('code', $code)->whereNull('description')->update(['description' => $text]);
        }
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A game's catalogue description in the players' other languages: {"tr": "…"}, next to the
 * English `description`. Games that already exist get the starting copy for their code
 * (database/data/game-descriptions.{language}.php); a language a game already has is never
 * overwritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->json('description_translations')->nullable()->after('description');
        });

        $copy = [];
        foreach (glob(database_path('data/game-descriptions.*.php')) ?: [] as $file) {
            $language = explode('.', basename($file))[1];
            /** @var array<string, string> $texts */
            $texts = require $file;
            foreach ($texts as $code => $text) {
                $copy[$code][$language] = $text;
            }
        }

        foreach (DB::table('games')->whereIn('code', array_keys($copy))->get(['id', 'code', 'description_translations']) as $game) {
            $current = is_string($game->description_translations) ? json_decode($game->description_translations, true) : null;
            $current = is_array($current) ? $current : [];
            $merged = $current + $copy[$game->code];
            if ($merged !== $current) {
                DB::table('games')->where('id', $game->id)->update(['description_translations' => json_encode($merged, JSON_UNESCAPED_UNICODE)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('description_translations');
        });
    }
};

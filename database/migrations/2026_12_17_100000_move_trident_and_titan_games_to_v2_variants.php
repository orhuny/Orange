<?php

declare(strict_types=1);

use App\Domain\Game\Engines\Slot\Maths\TumbleModel;
use App\Domain\Game\Engines\Slot\Models\StonesOfTheTitan;
use App\Domain\Game\Engines\Slot\Models\TridentOfPoseidon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Trident of Poseidon's v2 variants replace v1 (docs/slots/trident-of-poseidon-maths.md): the
 * same tables, with the bought spin's scatter split bringing the buy up to the RTP v1 published
 * and fell short of. Stones of the Titan draws from the same tables, so it gets the same v2.
 * Every game of the two on a v1 variant moves to its v2 twin, keeping its max win; its RTP
 * target and house edge are set to what v2 publishes for that cap. Bets keep the variant they
 * named, and v1 stays in the code so they still verify.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->move('v1-', 'v2-');
    }

    public function down(): void
    {
        $this->move('v2-', 'v1-');
    }

    private function move(string $from, string $to): void
    {
        /** @var array<string, TumbleModel> $models */
        $models = [TridentOfPoseidon::CODE => TridentOfPoseidon::model(), StonesOfTheTitan::CODE => StonesOfTheTitan::model()];
        foreach (DB::table('games')->where('type', 'slot')->get(['id', 'config']) as $game) {
            $config = is_string($game->config) ? json_decode($game->config, true) : (array) $game->config;
            $model = is_array($config) ? ($models[$config['model'] ?? ''] ?? null) : null;
            if ($model === null) {
                continue;
            }
            $variant = (string) ($config['variant'] ?? '');
            if (! str_starts_with($variant, $from)) {
                continue;
            }
            $next = $model->variants[$to.substr($variant, strlen($from))] ?? null;
            $cap = (int) ($config['max_win_x'] ?? intdiv($model->maxWin, 100)) * 100;
            $rtp = $next === null ? null : ($model->maxWinChoices($next)[$cap] ?? null);
            if ($rtp === null) {
                continue;
            }
            $config['variant'] = $next->id;
            DB::table('games')->where('id', $game->id)->update([
                'config' => json_encode($config),
                'rtp_target' => $rtp,
                'house_edge' => bcsub('1', $rtp, 4),
            ]);
        }
    }
};

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Domain\Game\Engines\Crash\CrashEngine;
use App\Domain\Game\Engines\EngineRegistry;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameRound;
use App\Domain\Game\Services\BetReplay;
use App\Support\AccessControl;
use App\Support\PlayerLanguage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /admin/replay/bets/{bet} — a settled bet played back in its own game page, with the game's
 * own visuals, from the result stored with it (the page's replay mode: no casino, no wallet, no
 * new bet). An admin panel route: signed-in users with bets.view, operator users only for their
 * own operator's bets. The bet page in the panel (ViewBet) shows it in a frame.
 */
class BetReplayController
{
    public function __construct(
        private readonly BetReplay $replay,
        private readonly EngineRegistry $engines,
    ) {}

    public function __invoke(Request $request, int $bet): Response
    {
        abort_unless((bool) auth()->user()?->can('bets.view'), 403);

        /** @var Bet $record */
        $record = AccessControl::scopeToOperator(Bet::query())
            ->with(['game', 'round', 'player', 'playerSeed', 'cashout'])
            ->findOrFail($bet);
        abort_unless($record->game instanceof Game && $this->replay->replayable($record), 404);

        $game = $record->game;
        // The game's words in the language asked for (?lang=), else the one the player played in.
        PlayerLanguage::use(PlayerLanguage::normalize($request->query('lang')) ?? $this->replay->language($record));
        $replay = $this->replay->payload($record) + ['autoplay' => $request->boolean('autoplay')];

        $view = $game->type === 'crash'
            ? view('crash', [
                'game' => $game,
                'scene' => CrashEngine::sceneOf($game),
                'roundChannel' => "game.{$game->code}",
                // The history strip as it was then: the rounds just before this one.
                'recentCrashes' => GameRound::query()
                    ->where('game_id', $game->id)
                    ->where('id', '<', $record->round_id)
                    ->whereIn('state', GameRound::CRASH_POINT_PUBLIC_STATES)
                    ->whereNotNull('crash_point')
                    ->latest('id')
                    ->limit(8)
                    ->get(['round_uuid', 'crash_point'])
                    ->map(fn (GameRound $round): array => ['round_uuid' => $round->round_uuid, 'crash_point' => (float) $round->crash_point])
                    ->values()
                    ->all(),
                // The replay fills the live bet list itself, as the round plays.
                'liveRounds' => ['current' => null, 'previous' => null],
                'rtp' => number_format((float) $game->rtp_target, 4, '.', ''),
                'replay' => $replay,
            ])
            : view("games.{$game->type}", [
                'game' => $game,
                'rtp' => number_format((float) $game->rtp_target, 4, '.', ''),
                'config' => $this->engines->forGame($game)->validateConfig($game, (array) $game->config),
                'allowedOrigins' => [],
                'replay' => $replay,
            ]);

        // Shown in the panel's frame only; never indexed.
        return response($view->render())
            ->header('Content-Security-Policy', "frame-ancestors 'self'")
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store')
            ->header('Content-Language', PlayerLanguage::current());
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PlayerLanguage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Player pages (the lobby, a game's host page, the game pages) answer in the language of
 * their URL (?lang=), English without one. A host page that opens a launch token switches to
 * the session's language itself (PlayPageController, LobbyPageController).
 */
class SetPlayerLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        PlayerLanguage::use(PlayerLanguage::fromRequest($request));

        /** @var Response $response */
        $response = $next($request);
        // Every language is its own page at the same address, told apart by ?lang=.
        $response->headers->set('Content-Language', PlayerLanguage::current());

        return $response;
    }
}

<?php

declare(strict_types=1);

use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withServerVariables;

// Players are never refused for asking too often: not a bet, not a page, not a round's details.
// Players in a venue, or behind a mobile carrier's NAT, share one address, so any per-address
// limit would stop real play.

it('puts no rate limit on the player API or the public game routes', function (): void {
    $limited = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route): bool => Str::startsWith($route->uri(), ['play-api/', 'v1/']))
        ->filter(fn (RoutingRoute $route): bool => collect($route->gatherMiddleware())->contains(
            fn (mixed $middleware): bool => is_string($middleware)
                && (Str::startsWith($middleware, 'throttle') || Str::startsWith($middleware, ThrottleRequests::class)),
        ))
        ->map(fn (RoutingRoute $route): string => $route->uri())
        ->values()
        ->all();

    expect($limited)->toBe([]);
});

it('answers a crash page asking for round details again and again from one address', function (): void {
    $uuid = (string) Str::uuid();

    withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
    foreach (range(1, 150) as $i) {
        expect(getJson("/v1/rounds/{$uuid}")->status())->not->toBe(429);
    }
});

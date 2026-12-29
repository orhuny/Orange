<?php

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind Cloudflare the app is reached over plain http but builds https URLs
        // (AppServiceProvider): trust the forwarded scheme so https signed URLs, such as
        // admin file uploads, validate.
        // And the client address: under Octane nginx proxies every request from 127.0.0.1,
        // so without X-Forwarded-For all players would share one IP, and one rate limit
        // (play-api's throttle), and the audit log would show 127.0.0.1. Only the connecting
        // peer is trusted, so the address is the last one it added: nginx must set the header
        // itself (proxy_set_header X-Forwarded-For $remote_addr), never pass on a client's.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_FOR);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Live updates are best effort (the round events are ShouldRescue): while Reverb is
        // down every broadcast fails, ten a second from crash:tick alone. Report one a minute.
        $exceptions->throttle(fn (Throwable $e): ?Limit => $e instanceof BroadcastException
            ? Limit::perMinute(1)->by('broadcast-failed')
            : null);
    })->create();

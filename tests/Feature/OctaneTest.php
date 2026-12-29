<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use function Pest\Laravel\withHeaders;
use function Pest\Laravel\withServerVariables;

// In production Octane (RoadRunner) sits behind nginx, which proxies every request from
// 127.0.0.1. The app must still see each player's own address: play-api's rate limit and the
// audit log go by it.
beforeEach(function (): void {
    Route::get('/_test/ip', fn (Request $request): string => (string) $request->ip());
});

it('sees the address nginx forwards, not nginx itself', function (): void {
    withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders(['X-Forwarded-For' => '203.0.113.7'])
        ->get('/_test/ip')
        ->assertSee('203.0.113.7');
});

it('takes the address nginx added, not one the client made up', function (): void {
    // proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for appends to the client's own.
    withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeaders(['X-Forwarded-For' => '198.51.100.1, 203.0.113.7'])
        ->get('/_test/ip')
        ->assertSee('203.0.113.7')
        ->assertDontSee('198.51.100.1');
});

it('uses the connecting address when nothing is forwarded', function (): void {
    withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->get('/_test/ip')->assertSee('192.0.2.10');
});

it('still trusts the forwarded scheme', function (): void {
    Route::get('/_test/secure', fn (Request $request): string => $request->secure() ? 'https' : 'http');

    withHeaders(['X-Forwarded-Proto' => 'https'])->get('/_test/secure')->assertSee('https');
});

it('lets a worker finish the longest assistant reply before RoadRunner stops it', function (): void {
    $budget = (float) config('assistant.timeout') * ((int) config('assistant.max_retries') + 1);

    expect((int) config('octane.max_execution_time'))->toBeGreaterThan((int) ceil($budget));
});

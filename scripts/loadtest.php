<?php

/*
 * A small load test: sends GET requests, many at a time, and reports how the app held up.
 * Only GET, so it never places a bet, cashes out or calls an operator's wallet.
 * Needs only PHP with curl. No Laravel, so it can run anywhere, also on the server itself.
 *
 *   php scripts/loadtest.php [options] URL [URL ...]
 *   php scripts/loadtest.php -c 10,50,100 -n 1000 http://127.0.0.1/up http://127.0.0.1/lobby
 *   php scripts/loadtest.php --player http://127.0.0.1          (the pages and APIs a player loads)
 *
 *   -c LIST     how many requests at the same time; a list runs one round per level (default 10)
 *   -n N        requests per round (default 500)
 *   -t SEC      give up on one request after SEC seconds (default 30)
 *   -H HEADER   extra header, e.g. -H 'Authorization: Bearer …' (repeatable)
 *   --player    test the player's pages and public game APIs under the given base URL
 *
 * The URLs are used in turn. Run it on the server against http://127.0.0.1 to measure the app
 * itself. From outside, through Cloudflare, you also measure your own connection, and
 * Cloudflare may start refusing so many requests from one address (403/429/503 from Cloudflare,
 * not from the app).
 */

declare(strict_types=1);

if (! extension_loaded('curl')) {
    fwrite(STDERR, "This needs PHP's curl extension.\n");
    exit(1);
}

$levels = [10];
$perRound = 500;
$timeout = 30;
$headers = ['Accept: text/html,application/json'];
$urls = [];
$player = false;

$args = array_slice($argv, 1);
while ($args !== []) {
    $arg = array_shift($args);
    match ($arg) {
        '-c' => $levels = array_values(array_filter(array_map('intval', explode(',', (string) array_shift($args))), fn (int $c): bool => $c > 0)),
        '-n' => $perRound = max(1, (int) array_shift($args)),
        '-t' => $timeout = max(1, (int) array_shift($args)),
        '-H' => $headers[] = (string) array_shift($args),
        '--player' => $player = true,
        '-h', '--help' => usage(0),
        default => str_starts_with($arg, '-') ? usage(1, "Unknown option {$arg}") : $urls[] = $arg,
    };
}

if ($urls === [] || $levels === []) {
    usage(1);
}

if ($player) {
    $base = rtrim($urls[0], '/');
    $urls = array_map(fn (string $path): string => $base.$path, [
        '/up', '/lobby', '/crash', '/games/slot', '/games/dice',
        '/v1/fairness/crash', '/v1/fairness/sugar-orchard', '/v1/fairness/dice',
    ]);
}

foreach ($urls as $url) {
    if (! preg_match('#^https?://#', $url)) {
        usage(1, "Not a URL: {$url}");
    }
}

printf("Load test: %d request(s) per round, URLs used in turn:\n  %s\n\n", $perRound, implode("\n  ", $urls));
printf("%6s %8s %9s %8s %8s %8s %8s %8s  %s\n", 'at once', 'done', 'req/s', 'p50 ms', 'p90 ms', 'p99 ms', 'max ms', 'failed', 'answers');

$summary = [];
foreach ($levels as $concurrency) {
    $round = runRound($urls, $perRound, $concurrency, $timeout, $headers);
    $summary[] = $round;
    printf(
        "%6d %8d %9.1f %8.0f %8.0f %8.0f %8.0f %7.1f%%  %s\n",
        $concurrency, $round['done'], $round['rps'], $round['p50'], $round['p90'], $round['p99'], $round['max'],
        $round['failedPct'], $round['answers'],
    );
    foreach (array_slice($round['examples'], 0, 3) as $example) {
        echo "         e.g. {$example}\n";
    }
}

echo "\n";
echo "at once = requests running at the same time; req/s = answered per second;\n";
echo "p50/p90/p99 = half / 90% / 99% of requests answered within this time;\n";
echo "failed = no answer, a timeout, or a 5xx/429 status.\n";

/**
 * @param  list<string>  $urls
 * @param  list<string>  $headers
 * @return array{done: int, rps: float, p50: float, p90: float, p99: float, max: float, failedPct: float, answers: string, examples: list<string>}
 */
function runRound(array $urls, int $total, int $concurrency, int $timeout, array $headers): array
{
    $multi = curl_multi_init();
    $active = [];
    $times = [];
    $statuses = [];
    $examples = [];
    $failed = 0;
    $sent = 0;

    $start = function () use (&$sent, &$active, $multi, $urls, $total, $timeout, $headers): void {
        if ($sent >= $total) {
            return;
        }
        $url = $urls[$sent % count($urls)];
        $sent++;
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'orange-loadtest',
            CURLOPT_ENCODING => '',
        ]);
        curl_multi_add_handle($multi, $handle);
        $active[spl_object_id($handle)] = $url;
    };

    $began = microtime(true);
    for ($i = 0; $i < $concurrency; $i++) {
        $start();
    }

    do {
        curl_multi_exec($multi, $running);
        curl_multi_select($multi, 0.05);
        while ($info = curl_multi_info_read($multi)) {
            $handle = $info['handle'];
            $url = $active[spl_object_id($handle)];
            unset($active[spl_object_id($handle)]);

            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $times[] = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000;
            if ($info['result'] !== CURLE_OK) {
                $failed++;
                $key = 'no answer';
                $examples[$key] ??= "{$key}: ".curl_error($handle)." ({$url})";
            } else {
                $key = (string) $status;
                if ($status >= 500 || $status === 429) {
                    $failed++;
                    $examples[$key] ??= "{$status} from {$url}";
                }
            }
            $statuses[$key] = ($statuses[$key] ?? 0) + 1;

            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
            $start();
        }
    } while ($running > 0 || $active !== []);
    curl_multi_close($multi);

    $seconds = max(0.001, microtime(true) - $began);
    sort($times);
    ksort($statuses);

    return [
        'done' => count($times),
        'rps' => count($times) / $seconds,
        'p50' => percentile($times, 50),
        'p90' => percentile($times, 90),
        'p99' => percentile($times, 99),
        'max' => $times === [] ? 0.0 : end($times),
        'failedPct' => $times === [] ? 0.0 : $failed * 100 / count($times),
        'answers' => implode(' ', array_map(fn (string $k, int $n): string => "{$k}×{$n}", array_keys($statuses), $statuses)),
        'examples' => array_values($examples),
    ];
}

/** @param  list<float>  $sorted */
function percentile(array $sorted, int $p): float
{
    if ($sorted === []) {
        return 0.0;
    }

    return $sorted[(int) min(count($sorted) - 1, max(0, ceil($p / 100 * count($sorted)) - 1))];
}

function usage(int $code, string $error = ''): never
{
    if ($error !== '') {
        fwrite(STDERR, "{$error}\n\n");
    }
    $help = (string) file_get_contents(__FILE__);
    preg_match('#/\*(.*?)\*/#s', $help, $m);
    fwrite($code === 0 ? STDOUT : STDERR, trim((string) preg_replace('#^ \* ?#m', '', $m[1] ?? '')).PHP_EOL);
    exit($code);
}

<?php

declare(strict_types=1);

namespace App\Support\LoadTest;

use CurlHandle;

/**
 * Sends requests, $concurrency at a time, and measures the answers (curl_multi, no framework
 * HTTP client: the load generator must stay light).
 */
final class HttpLoad
{
    /**
     * @param  callable(int): array{url: string, headers: list<string>, body: string}  $request  the $i-th POST
     * @return array{done: int, rps: float, p50: float, p90: float, p99: float, max: float, failedPct: float, statuses: array<int|string, int>, examples: list<string>}
     */
    public static function run(callable $request, int $total, int $concurrency, int $timeout = 30): array
    {
        $multi = curl_multi_init();
        /** @var array<int, string> $active url by handle id */
        $active = [];
        $times = [];
        $statuses = [];
        $examples = [];
        $failed = 0;
        $sent = 0;

        $start = function () use (&$sent, &$active, $multi, $request, $total, $timeout): void {
            if ($sent >= $total) {
                return;
            }
            $spec = $request($sent);
            $sent++;
            $handle = curl_init($spec['url']);
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $spec['body'],
                CURLOPT_HTTPHEADER => $spec['headers'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
                CURLOPT_USERAGENT => 'orange-loadtest',
            ]);
            curl_multi_add_handle($multi, $handle);
            $active[spl_object_id($handle)] = $spec['url'];
        };

        $began = microtime(true);
        for ($i = 0; $i < $concurrency; $i++) {
            $start();
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.05);
            while (($info = curl_multi_info_read($multi)) !== false) {
                /** @var CurlHandle $handle */
                $handle = $info['handle'];
                $url = $active[spl_object_id($handle)] ?? '';
                unset($active[spl_object_id($handle)]);

                $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
                $times[] = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000;
                if ($info['result'] !== CURLE_OK) {
                    $failed++;
                    $key = 'no answer';
                    $examples[$key] ??= "{$key}: ".curl_error($handle)." ({$url})";
                } else {
                    $key = (string) $status;
                    if ($status < 200 || $status >= 300) {
                        $failed++;
                        $body = substr(preg_replace('/\s+/', ' ', (string) curl_multi_getcontent($handle)) ?? '', 0, 160);
                        $examples[$key] ??= "{$status} from {$url}: {$body}";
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
            'p50' => self::percentile($times, 50),
            'p90' => self::percentile($times, 90),
            'p99' => self::percentile($times, 99),
            'max' => $times === [] ? 0.0 : $times[count($times) - 1],
            'failedPct' => $times === [] ? 0.0 : $failed * 100 / count($times),
            'statuses' => $statuses,
            'examples' => array_values($examples),
        ];
    }

    /** @param  list<float>  $sorted */
    private static function percentile(array $sorted, int $p): float
    {
        if ($sorted === []) {
            return 0.0;
        }

        return $sorted[(int) min(count($sorted) - 1, max(0, ceil($p / 100 * count($sorted)) - 1))];
    }
}

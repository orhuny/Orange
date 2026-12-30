<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Game\Models\Game;
use App\Support\LoadTest\BetLoadFixture;
use App\Support\LoadTest\HttpLoad;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * A load test of real bets: slot and dice spins through the player API, many at a time, as a
 * temporary operator whose wallet is a local stand-in, so no real money moves. Crash is left
 * out: its bets appear in real players' live bet lists. The operator, and with it every bet,
 * wallet transaction, session and player of the test, is deleted at the end.
 *
 *   sudo -u www-data php artisan loadtest:bets --concurrency=10,50,100 --bets=1000
 */
class LoadTestBetsCommand extends Command
{
    protected $signature = 'loadtest:bets
        {--concurrency=10,50,100 : Bets at the same time; a list runs one round per level}
        {--bets=500 : Bets per round}
        {--games= : Game codes, comma separated (default: every active slot and dice game)}
        {--players= : Test players (default: the highest concurrency)}
        {--wallet-ms=0 : How long the stand-in wallet takes to answer each call, in ms (a real operator\'s wallet is not instant)}
        {--url=http://127.0.0.1 : Where the app is reached (nginx on the server)}
        {--yes : Do not ask before starting}
        {--cleanup : Only delete what an interrupted test left behind}';

    protected $description = 'Load test real bets (slot, dice) as a temporary operator with a stand-in wallet, then delete it all';

    /** @var resource|null the stand-in wallet (php -S) */
    private $wallet = null;

    private bool $cleaned = false;

    public function handle(): int
    {
        if ($this->option('cleanup')) {
            $this->reportCleanup(BetLoadFixture::cleanup());

            return self::SUCCESS;
        }

        $levels = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('concurrency'))), fn (int $c): bool => $c > 0));
        $perRound = max(1, (int) $this->option('bets'));
        $players = max(1, (int) ($this->option('players') ?: max($levels ?: [1])));
        $walletMs = max(0, (int) $this->option('wallet-ms'));
        $base = rtrim((string) $this->option('url'), '/');
        if ($levels === []) {
            $this->error('--concurrency needs at least one number, e.g. 10,50,100');

            return self::INVALID;
        }

        $games = $this->games();
        if ($games === []) {
            $this->error('No active slot or dice game to bet on'.($this->option('games') ? ' among '.$this->option('games') : '').'.');

            return self::FAILURE;
        }

        $this->line('Bets per round: '.$perRound.' · at once: '.implode(', ', $levels).' · players: '.$players.' · wallet answers in '.$walletMs.' ms');
        $this->line('Games: '.implode(', ', array_map(fn (Game $game): string => (string) $game->code, $games)));
        $this->line('Every bet is real in the database, on a temporary operator deleted at the end. Run it at a quiet time: players share this server.');
        if (! $this->option('yes') && ! $this->confirm('Start the load test?')) {
            return self::SUCCESS;
        }

        $leftover = BetLoadFixture::cleanup();
        if ($leftover['operators'] > 0) {
            $this->warn('Deleted what an earlier test left behind first.');
        }

        if (extension_loaded('pcntl')) {
            $this->trap([SIGINT, SIGTERM], function (): never {
                $this->newLine();
                $this->warn('Stopped: deleting the test data…');
                $this->finish();
                exit(130);
            });
        }

        try {
            $walletUrl = $this->startWallet($walletMs, max($levels));
            $this->line('Creating the test operator, players and sessions…');
            $fixture = BetLoadFixture::create($games, $players, $walletUrl);
            $sessions = $fixture['sessions'];

            $this->newLine();
            $this->line(sprintf('%7s %8s %9s %8s %8s %8s %8s %8s  %s', 'at once', 'done', 'bets/s', 'p50 ms', 'p90 ms', 'p99 ms', 'max ms', 'failed', 'answers'));
            $placed = 0;
            foreach ($levels as $concurrency) {
                $round = HttpLoad::run(function (int $i) use ($sessions, $base): array {
                    $session = $sessions[$i % count($sessions)];

                    return [
                        'url' => "{$base}/play-api/games/{$session['code']}/bets",
                        'headers' => [
                            'Content-Type: application/json',
                            'Accept: application/json',
                            "Authorization: Bearer {$session['bearer']}",
                            'Idempotency-Key: loadtest-'.Str::lower(Str::random(24)),
                        ],
                        'body' => (string) json_encode(['amount' => $session['amount'], 'params' => $session['params']]),
                    ];
                }, $perRound, $concurrency);
                $placed += $round['statuses'][201] ?? 0;

                $this->line(sprintf(
                    '%7d %8d %9.1f %8.0f %8.0f %8.0f %8.0f %7.1f%%  %s',
                    $concurrency, $round['done'], $round['rps'], $round['p50'], $round['p90'], $round['p99'], $round['max'], $round['failedPct'],
                    implode(' ', array_map(fn (int|string $k, int $n): string => "{$k}×{$n}", array_keys($round['statuses']), $round['statuses'])),
                ));
                foreach (array_slice($round['examples'], 0, 3) as $example) {
                    $this->line("          e.g. {$example}");
                }
            }

            $this->checkLedger($fixture['operator']->id, $placed);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $this->finish();
        }

        $this->newLine();
        $this->line('bets/s = bets answered per second; p50/p90/p99 = half / 90% / 99% answered within this time;');
        $this->line('failed = anything but 201 (bet placed), or no answer.');

        return self::SUCCESS;
    }

    /** @return list<Game> */
    private function games(): array
    {
        $codes = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('games')))));

        return Game::query()
            ->whereIn('type', ['slot', 'dice'])
            ->where('status', 'active')
            ->when($codes !== [], fn ($query) => $query->whereIn('code', $codes))
            ->orderBy('code')
            ->get()
            ->all();
    }

    /** Every bet that was answered 201 is in the database, and its wallet calls were answered. */
    private function checkLedger(string $operatorId, int $placed): void
    {
        $bets = DB::table('bets')->where('operator_id', $operatorId)->count();
        $calls = DB::table('wallet_transactions')->where('operator_id', $operatorId)
            ->selectRaw('operator_callback_status as status, count(*) as n')->groupBy('operator_callback_status')
            ->pluck('n', 'status')->all();

        $this->newLine();
        $this->line("Bets in the database: {$bets} (answered as placed: {$placed})".($bets === $placed ? ' ✓' : ' ✗ MISMATCH'));
        $this->line('Wallet transactions: '.(implode(', ', array_map(fn (string $s, int $n): string => "{$s} {$n}", array_keys($calls), $calls)) ?: 'none'));
    }

    /** Starts the stand-in wallet on a free local port; returns its URL. */
    private function startWallet(int $walletMs, int $concurrency): string
    {
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        if ($probe === false) {
            throw new RuntimeException('Could not find a free local port for the stand-in wallet.');
        }
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);

        $command = [PHP_BINARY, '-S', "127.0.0.1:{$port}", base_path('scripts/loadtest-wallet.php')];
        if (PHP_OS_FAMILY !== 'Windows' && is_executable('/usr/bin/setsid')) {
            array_unshift($command, '/usr/bin/setsid'); // its own process group, so stopping it stops its workers too
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $env = array_merge(getenv(), [
            'PHP_CLI_SERVER_WORKERS' => (string) min(32, max(4, $concurrency)),
            'LOADTEST_WALLET_MS' => (string) $walletMs,
        ]);

        $process = proc_open($command, [['file', $null, 'r'], ['file', $null, 'w'], ['file', $null, 'w']], $pipes, base_path(), $env);
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start the stand-in wallet.');
        }
        $this->wallet = $process;

        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($socket !== false) {
                fclose($socket);

                return "http://127.0.0.1:{$port}";
            }
            usleep(100_000);
        }

        throw new RuntimeException("The stand-in wallet did not start on port {$port}.");
    }

    /** Deletes the test data and stops the stand-in wallet, once. */
    private function finish(): void
    {
        if (! $this->cleaned) {
            $this->cleaned = true;
            $this->reportCleanup(BetLoadFixture::cleanup());
        }

        if (is_resource($this->wallet)) {
            $pid = proc_get_status($this->wallet)['pid'];
            if ($pid > 0 && function_exists('posix_kill')) {
                @posix_kill(-$pid, 15); // the whole group: the server and its workers
            }
            proc_terminate($this->wallet);
            proc_close($this->wallet);
            $this->wallet = null;
        }
    }

    /** @param  array{operators: int, bets: int, wallet_transactions: int}  $counts */
    private function reportCleanup(array $counts): void
    {
        $this->line($counts['operators'] === 0
            ? 'No load test data to delete.'
            : "Deleted the test data: {$counts['operators']} operator(s), {$counts['bets']} bet(s), {$counts['wallet_transactions']} wallet transaction(s).");
    }
}

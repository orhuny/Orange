<?php

declare(strict_types=1);

namespace App\Domain\Game\Services;

use App\Domain\Game\Engines\Crash\CrashVerifier;
use App\Domain\Game\Engines\Dice\DiceVerifier;
use App\Domain\Game\Engines\Slot\Maths\LinesModel;
use App\Domain\Game\Engines\Slot\SlotModels;
use App\Domain\Game\Engines\Slot\SlotVerifier;
use App\Domain\Game\Enums\BetStatus;
use App\Domain\Game\Models\Bet;
use App\Domain\Game\Models\Cashout;
use App\Domain\Game\Models\Game;
use App\Domain\Game\Models\GameRound;
use App\Domain\Launch\Models\PlaySession;
use App\Domain\ProvablyFair\Models\PlayerSeed;
use App\Domain\ProvablyFair\Models\RngSeed;
use App\Domain\Wallet\Enums\WalletTransactionType;
use App\Domain\Wallet\Models\WalletTransaction;
use App\Support\PlayerLanguage;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A settled bet, kept as text (its stored outcome, written once with its payment), played back:
 * - payload(): what a game page's replay mode needs to play it with the game's own visuals;
 * - verify(): the fairness check, the result worked out again from the bet's seeds and compared
 *   with the stored one (an unrevealed server seed never leaves the server: only the verdict does);
 * - record(): the round step by step, in words;
 * - wallet(): the money it moved, as the casino's wallet answered.
 */
final class BetReplay
{
    /** A crash replay's betting countdown: long enough to see the round's bets come in. */
    private const CRASH_BETTING_SECONDS = 3;

    public function __construct(private readonly LiveBets $liveBets) {}

    /** Only a settled bet has a result to play back (a crash bet: once its round has crashed). */
    public function replayable(Bet $bet): bool
    {
        $status = $bet->getAttribute('status');
        if ($bet->game?->type === 'crash') {
            $round = $bet->round;

            return $round instanceof GameRound && $round->publicCrashPoint() !== null
                && in_array($status, [BetStatus::Won, BetStatus::Lost], true);
        }

        return in_array($status, [BetStatus::Won, BetStatus::Lost], true) && is_array($bet->getAttribute('outcome'));
    }

    /**
     * The language the player played the bet in: that of the newest play session the player had
     * opened by then (bets don't keep one). A bet placed through the operator's own page (relay
     * play) has no session: the default language.
     */
    public function language(Bet $bet): string
    {
        $placedAt = $bet->getAttribute('placed_at') ?? $bet->getAttribute('created_at');
        $language = $placedAt === null ? null : PlaySession::query()
            ->where('operator_id', $bet->operator_id)
            ->where('player_id', $bet->player_id)
            ->where('created_at', '<=', $placedAt)
            ->latest('created_at')
            ->value('language');

        return PlayerLanguage::normalize($language) ?? PlayerLanguage::default();
    }

    /**
     * What the game page's replay mode plays (resources/views/games/*.blade.php, crash.blade.php).
     *
     * @return array<string, mixed>
     */
    public function payload(Bet $bet): array
    {
        /** @var Game $game */
        $game = $bet->game;
        $balances = $this->balances($bet);
        $base = [
            'id' => $bet->id,
            'type' => $game->type,
            'game' => $game->code,
            'currency' => $bet->currency,
            'amount' => $this->money($bet->amount),
            'status' => $bet->getAttribute('status')?->value,
            'payout_amount' => $this->money($this->payout($bet)),
            'placed_at' => $bet->getAttribute('placed_at') instanceof CarbonInterface ? $bet->getAttribute('placed_at')->toIso8601String() : null,
            'player' => (string) $bet->player?->external_player_id,
            'balance_before' => $balances['before'],
            'balance_after_stake' => $balances['after_stake'],
            'balance_after' => $balances['after'],
        ];

        return match ($game->type) {
            'slot' => $base + $this->slotPayload($bet),
            'dice' => $base + ['params' => (array) $bet->getAttribute('params'), 'outcome' => (array) $bet->getAttribute('outcome'), 'fairness' => $this->publicSeeds($bet)],
            'crash' => $base + $this->crashPayload($bet),
            default => $base,
        };
    }

    /**
     * The result worked out again from the bet's seeds, compared with what was stored and paid.
     *
     * @return array{state: string, title: string, detail: string, checks: list<array{label: string, ok: bool, detail: string}>, seeds: array<string, mixed>}
     */
    public function verify(Bet $bet): array
    {
        $seeds = $this->publicSeeds($bet);
        if (! $this->replayable($bet)) {
            return ['state' => 'unavailable', 'title' => 'Not settled yet', 'detail' => 'A bet is checked once its result exists.', 'checks' => [], 'seeds' => $seeds];
        }

        try {
            $checks = match ($bet->game?->type) {
                'slot' => $this->slotChecks($bet),
                'dice' => $this->diceChecks($bet),
                'crash' => $this->crashChecks($bet),
                default => [],
            };
        } catch (Throwable $e) {
            report($e);

            return ['state' => 'unavailable', 'title' => 'Could not be checked', 'detail' => 'The result could not be worked out again: '.$e->getMessage(), 'checks' => [], 'seeds' => $seeds];
        }

        if ($checks === []) {
            return ['state' => 'unavailable', 'title' => 'Not checked', 'detail' => 'This game type has no fairness check yet.', 'checks' => [], 'seeds' => $seeds];
        }
        $ok = ! in_array(false, array_column($checks, 'ok'), true);

        return [
            'state' => $ok ? 'verified' : 'mismatch',
            'title' => $ok ? 'Verified' : 'Does not match',
            'detail' => $ok
                ? 'The result was worked out again from the bet\'s seeds and is identical to the one stored and paid.'
                : 'Worked out again from the bet\'s seeds, the result differs from the one stored. Investigate before answering the player.',
            'checks' => $checks,
            'seeds' => $seeds,
        ];
    }

    /**
     * The round in words, step by step: what the replay shows, as text.
     *
     * @return list<array{title: string, meta: string, win: ?string, steps: list<array<string, mixed>>}>
     */
    public function record(Bet $bet): array
    {
        if (! $this->replayable($bet)) {
            return [];
        }

        return match ($bet->game?->type) {
            'slot' => $this->slotRecord($bet),
            'dice' => $this->diceRecord($bet),
            'crash' => $this->crashRecord($bet),
            default => [],
        };
    }

    /**
     * The bet's wallet calls: debit, credit, rollback, with what the casino answered.
     *
     * @return list<array<string, mixed>>
     */
    public function wallet(Bet $bet): array
    {
        return WalletTransaction::query()->where('bet_id', $bet->id)->orderBy('id')->get()
            ->map(fn (WalletTransaction $tx): array => [
                'type' => $tx->getAttribute('type')?->value,
                'amount' => $this->money($tx->getAttribute('amount')),
                'currency' => (string) $tx->getAttribute('currency'),
                'status' => $tx->getAttribute('operator_callback_status')?->value,
                'balance_after' => $this->balanceIn($tx),
                'at' => $tx->getAttribute('created_at')?->toIso8601String(),
                'reference' => (string) $tx->getAttribute('idempotency_key'),
            ])->values()->all();
    }

    /** The game's lobby art, for the panel's header (null without one). */
    public function thumbnail(Game $game): ?string
    {
        return $game->thumbnail === null ? null : Storage::disk('public')->url($game->thumbnail);
    }

    // ---- Slots ---------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function slotPayload(Bet $bet): array
    {
        $params = (array) $bet->getAttribute('params');
        $outcome = (array) $bet->getAttribute('outcome');

        return [
            'mode' => (string) ($params['mode'] ?? 'base'),
            // The bet the player picked: the stake over what the mode costs (ante 1.25×, buy 100×…).
            'bet' => $this->money(bcdiv((string) $bet->amount, (string) ($params['cost'] ?? $outcome['cost'] ?? '1'), 8)),
            'outcome' => $outcome,
            'fairness' => $this->publicSeeds($bet),
        ];
    }

    /** @return list<array{label: string, ok: bool, detail: string}> */
    private function slotChecks(Bet $bet): array
    {
        $seed = $this->playerSeed($bet);
        $stored = (array) $bet->getAttribute('outcome');
        $again = app(SlotVerifier::class)->verify($bet->game, (string) $seed->server_seed, (string) $seed->client_seed, (int) $bet->nonce, (array) $bet->getAttribute('params'));
        $same = $again['outcome'] === $stored;
        $spins = count((array) ($stored['spins'] ?? []));

        return [
            ['label' => 'Seeds', 'ok' => true, 'detail' => "Server seed {$this->short($seed->server_seed_hash)} · client seed {$seed->client_seed} · nonce {$bet->nonce}"],
            ['label' => 'Every grid and win', 'ok' => $same, 'detail' => $same
                ? "All {$spins} ".($spins === 1 ? 'spin' : 'spins').' identical: grids, tumbles, multipliers and free spins.'
                : 'The result worked out again differs from the stored one.'],
            $this->payoutCheck($bet, (string) $again['payout_multiplier'], (bool) $again['win']),
        ];
    }

    /** @return list<array{title: string, meta: string, win: ?string, steps: list<array<string, mixed>>}> */
    private function slotRecord(Bet $bet): array
    {
        $outcome = (array) $bet->getAttribute('outcome');
        $model = SlotModels::get((string) ($outcome['model'] ?? ''));
        $names = array_combine($model->symbols, $model->symbolNames);
        $images = $this->symbolImages($bet->game);
        $base = $this->slotPayload($bet)['bet'];
        $mode = (string) ($outcome['mode'] ?? 'base');
        $lines = $model instanceof LinesModel;
        $sym = fn (string $letter): array => ['name' => $names[$letter] ?? $letter, 'img' => $images[$letter] ?? null];
        $win = fn (string $x): string => $this->money(bcmul($base, $x, 8)).' '.$bet->currency;

        $spins = (array) ($outcome['spins'] ?? []);
        $first = (array) array_shift($spins);
        $sections = [[
            'title' => match ($mode) {
                'buy' => 'Bought spin', 'super' => 'Super buy spin', 'ante' => 'Spin with the ante bet', default => 'Spin'
            },
            'meta' => 'Bet '.$base.' '.$bet->currency.' · stake '.$this->money($bet->amount).' '.$bet->currency,
            'win' => $win((string) ($first['win_x'] ?? '0')),
            'steps' => $lines ? $this->lineSteps($first, $sym, $win, false) : $this->tumbleSteps($first, $sym, $win, false),
        ]];

        $total = count($spins);
        foreach ($spins as $i => $spin) {
            $spin = (array) $spin;
            $steps = $lines ? $this->lineSteps($spin, $sym, $win, true) : $this->tumbleSteps($spin, $sym, $win, true);
            $sections[] = [
                'title' => 'Free spin '.($i + 1).' of '.$total,
                'meta' => $lines ? 'Amore ×'.($spin['amore'] ?? 1) : (isset($spin['tide']) ? 'Tide ×'.$spin['tide'] : ''),
                'win' => $win((string) ($spin['win_x'] ?? '0')),
                'steps' => $steps,
            ];
        }

        $sections[] = [
            'title' => 'Result',
            'meta' => ($outcome['max_win_reached'] ?? false) ? 'Max win reached: the round ended there' : '',
            'win' => $win((string) ($outcome['total_win_x'] ?? '0')),
            'steps' => [
                ['kind' => 'total', 'text' => 'Total win '.($outcome['total_win_x'] ?? '0').'× the bet'
                    .((int) ($outcome['free_spins'] ?? 0) > 0 ? ' · '.$outcome['free_spins'].' free spins paid '.($outcome['free_spins_win_x'] ?? '0').'×' : '')],
                ['kind' => 'paid', 'text' => 'Paid '.$this->money($this->payout($bet)).' '.$bet->currency.' (payout multiplier '.($outcome['payout_multiplier'] ?? '0').' of the stake)'],
            ],
        ];

        return $sections;
    }

    /**
     * A tumbling spin's steps: each tumble's wins, the multipliers, the scatters.
     *
     * @param  array<string, mixed>  $spin
     * @param  callable(string): array{name: string, img: ?string}  $sym
     * @param  callable(string): string  $win
     * @return list<array<string, mixed>>
     */
    private function tumbleSteps(array $spin, callable $sym, callable $win, bool $free): array
    {
        $steps = [];
        foreach ((array) ($spin['tumbles'] ?? []) as $n => $tumble) {
            foreach ((array) ($tumble['wins'] ?? []) as $w) {
                $steps[] = ['kind' => 'win', 'label' => 'Tumble '.($n + 1), 'count' => (int) $w['count'], 'symbol' => $sym((string) $w['symbol']),
                    'text' => $w['count'].' × '.$sym((string) $w['symbol'])['name'].' pays '.$w['win_x'].'×', 'amount' => $win((string) $w['win_x'])];
            }
        }
        if ($steps === []) {
            $steps[] = ['kind' => 'none', 'text' => 'No winning symbols'];
        }
        $mults = array_merge((array) ($spin['mults'] ?? []), ...array_map(fn ($t): array => (array) ($t['fill_mults'] ?? []), (array) ($spin['tumbles'] ?? [])));
        if ($mults !== []) {
            $applied = (int) ($spin['multiplier'] ?? 0);
            $steps[] = ['kind' => 'mult', 'text' => 'Multipliers ×'.implode(', ×', $mults)
                .($applied > 0 ? ' → ×'.$applied.($free && isset($spin['tide']) ? ' join the Tide' : ' applied') : ' (no win to multiply)')];
        }
        if (isset($spin['tide']) && (int) $spin['tide'] > 0 && (float) ($spin['win_x'] ?? 0) > 0) {
            $steps[] = ['kind' => 'tide', 'text' => 'The win is multiplied by the whole ×'.$spin['tide']];
        }
        if ((float) ($spin['scatter_win_x'] ?? 0) > 0) {
            $steps[] = ['kind' => 'scatter', 'text' => 'Scatters pay '.$spin['scatter_win_x'].'×', 'amount' => $win((string) $spin['scatter_win_x'])];
        }
        if ((int) ($spin['free_spins_awarded'] ?? 0) > 0) {
            $steps[] = ['kind' => 'feature', 'text' => $spin['free_spins_awarded'].' free spins awarded'];
        }
        if ((int) ($spin['retrigger'] ?? 0) > 0) {
            $steps[] = ['kind' => 'feature', 'text' => '+'.$spin['retrigger'].' free spins'];
        }

        return $steps;
    }

    /**
     * A paylines spin's steps: the winning lines, the wilds, the scatters, the amore.
     *
     * @param  array<string, mixed>  $spin
     * @param  callable(string): array{name: string, img: ?string}  $sym
     * @param  callable(string): string  $win
     * @return list<array<string, mixed>>
     */
    private function lineSteps(array $spin, callable $sym, callable $win, bool $free): array
    {
        $steps = [];
        foreach ((array) ($spin['lines'] ?? []) as $line) {
            $m = (int) ($line['multiplier'] ?? 1);
            $steps[] = ['kind' => 'win', 'label' => 'Line '.$line['line'], 'count' => (int) $line['count'], 'symbol' => $sym((string) $line['symbol']),
                'text' => $line['count'].' × '.$sym((string) $line['symbol'])['name'].($m > 1 ? ' with wilds ×'.$m : '').' pays '.$line['win_x'].'×',
                'amount' => $win((string) $line['win_x'])];
        }
        if ($steps === []) {
            $steps[] = ['kind' => 'none', 'text' => 'No winning lines'];
        }
        $wilds = array_values(array_filter((array) ($spin['wilds'] ?? []), fn ($v): bool => (int) $v > 0));
        if ($wilds !== []) {
            $steps[] = ['kind' => 'mult', 'text' => count($wilds).' '.(count($wilds) === 1 ? 'wild' : 'wilds').' ('.implode(', ', array_map(fn ($v): string => (int) $v > 1 ? '×'.$v : 'plain', $wilds)).')'
                .($free ? ' · Amore now ×'.($spin['amore'] ?? 1) : '')];
        }
        if ((int) ($spin['scatters'] ?? 0) > 0) {
            $steps[] = ['kind' => 'scatter', 'text' => $spin['scatters'].' '.((int) $spin['scatters'] === 1 ? 'scatter' : 'scatters')
                .((float) ($spin['scatter_win_x'] ?? 0) > 0 ? ' pay '.$spin['scatter_win_x'].'×' : ''),
                'amount' => (float) ($spin['scatter_win_x'] ?? 0) > 0 ? $win((string) $spin['scatter_win_x']) : null];
        }
        if ((int) ($spin['free_spins_awarded'] ?? 0) > 0) {
            $steps[] = ['kind' => 'feature', 'text' => $spin['free_spins_awarded'].' free spins awarded'];
        }
        if ((int) ($spin['retrigger'] ?? 0) > 0) {
            $steps[] = ['kind' => 'feature', 'text' => '+'.$spin['retrigger'].' free spins'];
        }

        return $steps;
    }

    /** @return array<string, string> the theme's symbol art, by letter */
    private function symbolImages(?Game $game): array
    {
        $key = (string) (((array) $game?->getAttribute('config'))['theme'] ?? '');
        $file = resource_path("views/games/slot/themes/{$key}/theme.php");
        if ($key === '' || ! is_file($file)) {
            return [];
        }
        try {
            $theme = require $file;
        } catch (Throwable) {
            return [];
        }

        return array_filter(array_map(fn ($s): string => (string) ($s['img'] ?? ''), (array) ($theme['symbols'] ?? [])));
    }

    // ---- Dice ----------------------------------------------------------------------------------

    /** @return list<array{label: string, ok: bool, detail: string}> */
    private function diceChecks(Bet $bet): array
    {
        $seed = $this->playerSeed($bet);
        $stored = (array) $bet->getAttribute('outcome');
        $params = (array) $bet->getAttribute('params');
        $again = app(DiceVerifier::class)->verify($bet->game, (string) $seed->server_seed, (string) $seed->client_seed, (int) $bet->nonce, $params);
        $same = (string) $again['roll'] === (string) ($stored['roll'] ?? '') && $again['win'] === (bool) ($stored['win'] ?? false);

        return [
            ['label' => 'Seeds', 'ok' => true, 'detail' => "Server seed {$this->short($seed->server_seed_hash)} · client seed {$seed->client_seed} · nonce {$bet->nonce}"],
            ['label' => 'The roll', 'ok' => $same, 'detail' => $same ? "Rolled {$again['roll']} again, as stored." : "Worked out again: {$again['roll']}; stored: ".($stored['roll'] ?? '—').'.'],
            $this->payoutCheck($bet, (string) $again['payout_multiplier'], (bool) $again['win']),
        ];
    }

    /** @return list<array{title: string, meta: string, win: ?string, steps: list<array<string, mixed>>}> */
    private function diceRecord(Bet $bet): array
    {
        $o = (array) $bet->getAttribute('outcome');
        $under = ($o['direction'] ?? 'under') === 'under';
        $chance = $under ? (float) ($o['target'] ?? 0) : 100 - (float) ($o['target'] ?? 0);
        $won = (bool) ($o['win'] ?? false);

        return [[
            'title' => 'Roll',
            'meta' => 'Stake '.$this->money($bet->amount).' '.$bet->currency,
            'win' => $this->money($this->payout($bet)).' '.$bet->currency,
            'steps' => [
                ['kind' => 'bet', 'text' => ($under ? 'Under ' : 'Over ').($o['target'] ?? '—').' · win chance '.number_format($chance, 2).'% · pays '.(float) ($o['payout_multiplier'] ?? 0).'×'],
                ['kind' => $won ? 'win' : 'none', 'text' => 'Rolled '.($o['roll'] ?? '—').($won ? ': a win' : ': no win')],
                ['kind' => 'paid', 'text' => 'Paid '.$this->money($this->payout($bet)).' '.$bet->currency],
            ],
        ]];
    }

    // ---- Crash ---------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function crashPayload(Bet $bet): array
    {
        /** @var GameRound $round */
        $round = $bet->round;
        $cashout = $this->crashCashout($bet);
        $rows = $this->liveBets->forRound($round);
        // Every bet of the round at take-off, then each cash-out at its own multiplier.
        $cashouts = array_values(array_filter(array_map(fn (array $row): ?array => $row['multiplier'] === null ? null
            : ['id' => $row['id'], 'multiplier' => (float) $row['multiplier'], 'payout' => $row['payout']], $rows)));
        usort($cashouts, fn (array $a, array $b): int => $a['multiplier'] <=> $b['multiplier']);

        return [
            'round' => [
                'uuid' => $round->round_uuid,
                'crash_point' => (float) $round->crash_point,
                'growth_rate' => (float) config('crash.growth_rate', 0.06),
                'betting_seconds' => self::CRASH_BETTING_SECONDS,
            ],
            'auto_cashout_at' => $bet->auto_cashout_at === null ? null : (float) $bet->auto_cashout_at,
            'cashout' => $cashout,
            'bets' => array_map(fn (array $row): array => ['multiplier' => null, 'payout' => null] + $row, $rows),
            'cashouts' => $cashouts,
            'fairness' => $this->publicSeeds($bet),
        ];
    }

    /** @return array{multiplier: float, payout: string, auto: bool}|null */
    private function crashCashout(Bet $bet): ?array
    {
        if ($bet->getAttribute('status') !== BetStatus::Won) {
            return null;
        }
        $cashout = $this->cashoutOf($bet);
        $multiplier = $bet->multiplier ?? $cashout?->multiplier;

        return $multiplier === null ? null : [
            'multiplier' => (float) $multiplier,
            'payout' => $this->money($this->payout($bet)),
            'auto' => $cashout instanceof Cashout
                ? (bool) $cashout->is_auto
                : $bet->auto_cashout_at !== null && bccomp((string) $bet->auto_cashout_at, (string) $multiplier, 2) === 0,
        ];
    }

    /** @return list<array{label: string, ok: bool, detail: string}> */
    private function crashChecks(Bet $bet): array
    {
        /** @var GameRound $round */
        $round = $bet->round;
        /** @var RngSeed $seed */
        $seed = $round->serverSeed()->firstOrFail();
        $again = app(CrashVerifier::class)->verify($bet->game, (string) $seed->server_seed, (string) $round->client_seed, (int) $round->nonce, []);
        $stored = number_format((float) $round->crash_point, 2, '.', '');
        $same = number_format((float) $again['crash_point'], 2, '.', '') === $stored;
        $cashout = $this->crashCashout($bet);
        $fair = $cashout === null || $cashout['multiplier'] <= (float) $round->crash_point;

        $checks = [
            ['label' => 'Seeds', 'ok' => true, 'detail' => "Round server seed {$this->short($seed->server_seed_hash)} · client seed {$round->client_seed} · nonce {$round->nonce}"],
            ['label' => 'Crash point', 'ok' => $same, 'detail' => $same
                ? "{$stored}× worked out again, as stored (with the game's current house edge, 1 in {$again['house_edge_divisor']})."
                : 'Worked out again: '.number_format((float) $again['crash_point'], 2).'×; stored: '.$stored.'× (with the game\'s current house edge: it may have changed since).'],
            ['label' => 'Cash-out before the crash', 'ok' => $fair, 'detail' => $cashout === null
                ? 'No cash-out: the bet was lost at '.$stored.'×.'
                : 'Cashed out at '.number_format($cashout['multiplier'], 2).'×, before '.$stored.'×.'],
        ];
        if ($cashout !== null) {
            $checks[] = $this->payoutCheck($bet, (string) $cashout['multiplier'], true);
        }

        return $checks;
    }

    /** @return list<array{title: string, meta: string, win: ?string, steps: list<array<string, mixed>>}> */
    private function crashRecord(Bet $bet): array
    {
        /** @var GameRound $round */
        $round = $bet->round;
        $cashout = $this->crashCashout($bet);
        $time = fn ($at): string => $at === null ? '' : $at->format('H:i:s');
        $steps = array_values(array_filter([
            ['kind' => 'event', 'time' => $time($round->betting_opened_at), 'text' => 'Betting opened for round '.substr((string) $round->round_uuid, 0, 8)],
            ['kind' => 'bet', 'time' => $time($bet->placed_at), 'text' => 'Bet placed: '.$this->money($bet->amount).' '.$bet->currency
                .($bet->auto_cashout_at !== null ? ' · auto cash-out at '.number_format((float) $bet->auto_cashout_at, 2).'×' : ' · no auto cash-out')],
            ['kind' => 'start', 'time' => $time($round->started_at), 'text' => 'Round started: the multiplier climbs from 1.00×'],
            $cashout === null ? null : ['kind' => 'win', 'time' => $time($this->cashoutOf($bet)?->cashed_out_at), 'text' => ($cashout['auto'] ? 'Auto cash-out' : 'Cashed out').' at '.number_format($cashout['multiplier'], 2).'×',
                'amount' => $cashout['payout'].' '.$bet->currency],
            ['kind' => $cashout === null ? 'loss' : 'crash', 'time' => $time($round->crashed_at), 'text' => 'Crashed at '.number_format((float) $round->crash_point, 2).'×'.($cashout === null ? ': the bet is lost' : '')],
            ['kind' => 'paid', 'text' => 'Paid '.$this->money($this->payout($bet)).' '.$bet->currency],
        ]));

        return [['title' => 'Round', 'meta' => 'Stake '.$this->money($bet->amount).' '.$bet->currency, 'win' => $this->money($this->payout($bet)).' '.$bet->currency, 'steps' => $steps]];
    }

    // ---- Shared ----------------------------------------------------------------------------------

    /**
     * The bet's seeds as a player may see them: the server seed itself only once revealed.
     *
     * @return array<string, mixed>
     */
    private function publicSeeds(Bet $bet): array
    {
        if ($bet->game?->type === 'crash') {
            $round = $bet->round;
            $seed = $round?->serverSeed()->first();

            return [
                'kind' => 'round',
                'server_seed_hash' => $seed?->server_seed_hash,
                'server_seed' => $seed instanceof RngSeed && $seed->isRevealed() ? $seed->server_seed : null,
                'client_seed' => $round?->client_seed,
                'nonce' => $round?->nonce,
            ];
        }
        $seed = $bet->playerSeed;

        return [
            'kind' => 'player',
            'server_seed_hash' => $seed?->server_seed_hash,
            'server_seed' => $seed instanceof PlayerSeed && $seed->isRevealed() ? $seed->server_seed : null,
            'client_seed' => $seed?->client_seed,
            'nonce' => $bet->nonce,
        ];
    }

    private function playerSeed(Bet $bet): PlayerSeed
    {
        $seed = $bet->playerSeed;
        if (! $seed instanceof PlayerSeed) {
            throw new \RuntimeException('the bet has no seed pair.');
        }

        return $seed;
    }

    /** @return array{label: string, ok: bool, detail: string} */
    private function payoutCheck(Bet $bet, string $multiplier, bool $won): array
    {
        $expected = '0.00000000';
        if ($won) {
            $expected = bcmul((string) $bet->amount, $multiplier, 8);
            if ($bet->max_payout !== null && bccomp($expected, (string) $bet->max_payout, 8) > 0) {
                $expected = bcadd((string) $bet->max_payout, '0', 8);
            }
        }
        $paid = $this->payout($bet);
        $ok = bccomp($expected, $paid, 2) === 0;

        $capped = $won && $bet->max_payout !== null && bccomp($expected, bcmul((string) $bet->amount, $multiplier, 8), 8) < 0;

        return ['label' => 'Payout', 'ok' => $ok, 'detail' => match (true) {
            ! $ok => 'Expected '.$this->money($expected).' '.$bet->currency.', paid '.$this->money($paid).' '.$bet->currency.'.',
            ! $won => 'Nothing paid: the bet lost, as worked out again.',
            default => 'Paid '.$this->money($paid).' '.$bet->currency.': the stake × '.rtrim(rtrim($multiplier, '0'), '.').($capped ? ', capped at the casino\'s max win' : '').'.',
        }];
    }

    private function payout(Bet $bet): string
    {
        return (string) ($bet->payout_amount ?? $this->cashoutOf($bet)->payout_amount ?? '0');
    }

    /** A crash bet's cash-out, if it has one (bets of other games never do). */
    private function cashoutOf(Bet $bet): ?Cashout
    {
        $cashout = $bet->getRelationValue('cashout');

        return $cashout instanceof Cashout ? $cashout : null;
    }

    /** @return array{before: ?string, after_stake: ?string, after: ?string} the player's balance as the casino's wallet reported it */
    private function balances(Bet $bet): array
    {
        $txs = WalletTransaction::query()->where('bet_id', $bet->id)->orderBy('id')->get();
        $debit = $txs->first(fn (WalletTransaction $tx): bool => $tx->getAttribute('type') === WalletTransactionType::Debit);
        $credit = $txs->last(fn (WalletTransaction $tx): bool => $tx->getAttribute('type') === WalletTransactionType::Credit);
        $afterStake = $debit instanceof WalletTransaction ? $this->balanceIn($debit) : null;
        $after = $credit instanceof WalletTransaction ? $this->balanceIn($credit) : null;

        return [
            'before' => $afterStake === null ? null : $this->money(bcadd($afterStake, (string) $bet->amount, 8)),
            'after_stake' => $afterStake,
            'after' => $after ?? ($afterStake !== null && $bet->getAttribute('status') === BetStatus::Lost ? $afterStake : null),
        ];
    }

    private function balanceIn(WalletTransaction $tx): ?string
    {
        $balance = ((array) $tx->getAttribute('operator_response'))['balance_after'] ?? null;

        return is_numeric($balance) ? $this->money((string) $balance) : null;
    }

    private function money(mixed $value): string
    {
        return bcadd(is_numeric($value) ? (string) $value : '0', '0', 2);
    }

    private function short(?string $hash): string
    {
        return $hash === null ? '—' : substr($hash, 0, 12).'…';
    }
}

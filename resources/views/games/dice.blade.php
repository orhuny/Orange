<!DOCTYPE html>
<html lang="{{ \App\Support\PlayerLanguage::current() }}">
<head>
    <meta charset="utf-8">
    @include('play.i18n', ['areas' => ['dice']])
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dice</title>
    <style>
        :root { --bg: #04121f; --panel: #0b2236; --line: #17405f; --text: #e2e8f0; --muted: #8aa4bd;
                --accent: #ff8a00; --win: #22c55e; --loss: #ef4444; }
        * { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; background: var(--bg); color: var(--text);
                     font: 15px/1.4 system-ui, -apple-system, Segoe UI, sans-serif; }
        main { max-width: 720px; margin: 0 auto; padding: 16px; display: grid; gap: 16px; }
        header { display: flex; justify-content: space-between; align-items: center; color: var(--muted); }
        .panel { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px; }
        .roll { font-size: 64px; font-weight: 700; text-align: center; letter-spacing: 1px; font-variant-numeric: tabular-nums; }
        .roll.win { color: var(--win); } .roll.loss { color: var(--loss); }
        .verdict { text-align: center; min-height: 1.4em; color: var(--muted); }
        .track { position: relative; height: 10px; border-radius: 5px; background: var(--loss); margin: 12px 0 4px; }
        .track .win-zone { position: absolute; top: 0; bottom: 0; background: var(--win); border-radius: 5px; }
        input[type=range] { width: 100%; accent-color: var(--accent); }
        .row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        .row div { background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: 8px; text-align: center; }
        .row small { display: block; color: var(--muted); }
        .controls { display: grid; grid-template-columns: 1fr auto auto; gap: 8px; align-items: center; }
        input[type=text] { width: 100%; padding: 10px; border-radius: 8px; border: 1px solid var(--line);
                           background: var(--bg); color: var(--text); font-size: 16px; }
        button { padding: 10px 16px; border-radius: 8px; border: 1px solid var(--line); background: var(--bg);
                 color: var(--text); font-size: 15px; cursor: pointer; }
        button.primary { background: var(--accent); border-color: var(--accent); color: #111; font-weight: 700; }
        button:disabled { opacity: .5; cursor: not-allowed; }
        .toggle[aria-pressed=true] { border-color: var(--accent); color: var(--accent); }
        .history { display: flex; gap: 6px; flex-wrap: wrap; }
        .history span { padding: 2px 8px; border-radius: 999px; font-variant-numeric: tabular-nums; }
        .history .win { background: rgba(34,197,94,.15); color: var(--win); }
        .history .loss { background: rgba(239,68,68,.15); color: var(--loss); }
        .fair { color: var(--muted); font-size: 12px; word-break: break-all; }
        .status { color: var(--muted); font-size: 13px; min-height: 1.2em; }
        .status.err { color: var(--loss); }
        @media (max-width: 480px) { .roll { font-size: 48px; } .row { grid-template-columns: 1fr 1fr 1fr; gap: 6px; } }
        /* Phones: bigger targets for thumbs. */
        @media (max-width: 480px), (orientation: landscape) and (max-height: 520px) {
            .controls button, .controls input[type=text] { min-height: 48px; font-size: 16px; }
            .controls button.primary { min-height: 52px; font-size: 17px; }
        }
        /* Phones on their side: the roll and the controls side by side, so Roll is on the screen. */
        @media (orientation: landscape) and (max-height: 520px) {
            main { max-width: 980px; grid-template-columns: minmax(0, 1.15fr) minmax(0, 1fr); gap: 10px; padding: 10px 14px; align-items: start; }
            main > header, main > .panel:last-child { grid-column: 1 / -1; }
            .panel { padding: 12px; }
            .roll { font-size: 40px; }
            .track { margin: 8px 0 2px; }
            .row { gap: 6px; }
            .row div { padding: 5px; }
            .controls { align-self: stretch; align-content: center; }
        }
        .head-tools { display: flex; align-items: center; gap: 12px; }
        .rules-btn { padding: 4px 12px; font-size: 13px; border-radius: 999px; color: var(--muted); }
        .rules-btn:hover { color: var(--text); border-color: var(--accent); }
        /* Rules: a native dialog over the page. */
        dialog.rules { width: min(640px, calc(100vw - 24px)); max-height: min(86vh, 900px); padding: 0; border: 1px solid var(--line); border-radius: 14px;
                       background: var(--panel); color: var(--text); box-shadow: 0 24px 60px rgba(0, 0, 0, .6); }
        dialog.rules::backdrop { background: rgba(2, 8, 16, .72); }
        .rules-head { position: sticky; top: 0; display: flex; justify-content: space-between; align-items: center; padding: 14px 18px;
                      background: var(--panel); border-bottom: 1px solid var(--line); }
        .rules-head h2 { margin: 0; font-size: 18px; }
        .rules-body { padding: 4px 18px 18px; line-height: 1.55; }
        /* It scrolls inside its frame (a scrollbar on the rounded box is drawn over its corner);
           the heading and Close stay in view. */
        dialog.rules[open] { display: flex; flex-direction: column; overflow: hidden; }
        dialog.rules > * { flex: none; }
        dialog.rules > .rules-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; overscroll-behavior: contain;
                                     scrollbar-width: thin; scrollbar-color: color-mix(in srgb, var(--accent) 60%, transparent) transparent; }
        .rules-body h3 { margin: 18px 0 6px; font-size: 13px; letter-spacing: .08em; text-transform: uppercase; color: var(--accent); }
        .rules-body p, .rules-body ul, .rules-body ol { margin: 0 0 6px; }
        .rules-body ul, .rules-body ol { padding-left: 20px; }
        .rules-body li + li { margin-top: 4px; }
        .rules-body .muted { color: var(--muted); font-size: 13px; word-break: break-word; }
        /* A replay (the admin panel): its tag, and a roll that spins before it lands. */
        .replay-tag { display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px 4px 8px; border-radius: 999px; font-size: 12px; font-weight: 600;
                      color: #fff; background: rgba(255, 77, 94, .14); box-shadow: inset 0 0 0 1px rgba(255, 77, 94, .4); }
        .replay-tag i { width: 7px; height: 7px; border-radius: 50%; background: #ff4d5e; animation: replay-dot 1.4s ease-in-out infinite; }
        .replay-tag b { letter-spacing: .12em; text-transform: uppercase; font-size: 11px; }
        @keyframes replay-dot { 50% { opacity: .35; } }
        .roll.spinning { color: var(--muted); filter: blur(.4px); }
    </style>
</head>
<body>
<main>
    <header><strong>Dice @if (! empty($replay))<span class="replay-tag" role="note"><i aria-hidden="true"></i><b>{{ __('Replay') }}</b>{{ __('Bet #:id', ['id' => $replay['id']]) }}</span>@endif</strong><span class="head-tools"><button type="button" class="rules-btn" id="rules-btn" aria-haspopup="dialog">{{ __('Rules') }}</button><span id="balance">—</span></span></header>

    <section class="panel" aria-live="polite">
        <div class="roll" id="roll">00.00</div>
        <div class="verdict" id="verdict">{{ __('Pick a target and roll.') }}</div>
        <div class="track" aria-hidden="true"><div class="win-zone" id="zone"></div></div>
        <input type="range" id="target" min="0.01" max="99.99" step="0.01" value="50.00" aria-label="{{ __('Target') }}">
        <div class="row">
            <div><small>{{ __('Target') }}</small><span id="targetOut">50.00</span></div>
            <div><small>{{ __('Win chance') }}</small><span id="chanceOut">50.00%</span></div>
            <div><small>{{ __('Multiplier') }}</small><span id="multOut">—</span></div>
        </div>
    </section>

    <section class="panel controls">
        <input type="text" id="amount" inputmode="decimal" value="1.00" aria-label="{{ __('Stake') }}">
        <button class="toggle" id="under" aria-pressed="true">{{ __('Under') }}</button>
        <button class="toggle" id="over" aria-pressed="false">{{ __('Over') }}</button>
        <button class="primary" id="roll-btn" style="grid-column: 1 / -1" disabled>{{ __('Roll') }}</button>
        <div class="status" id="status" style="grid-column: 1 / -1">{{ __('Waiting for the casino…') }}</div>
    </section>

    <section class="panel">
        <div class="history" id="history"></div>
        <p class="fair" id="fair">{{ __('Each roll is provably fair: verify it with the revealed server seed at :url.', ['url' => url('/v1/fairness/dice')]) }}</p>
    </section>
</main>

{{-- The game rules. The figures (RTP, win chance range, multipliers, limits) are filled in by the script. --}}
<dialog class="rules" id="rules" aria-labelledby="rules-title">
    <div class="rules-head"><h2 id="rules-title">{{ __('Game rules') }}</h2><button type="button" id="rules-close">{{ __('Close') }}</button></div>
    <div class="rules-body">
        <h3>{{ __('Game overview') }}</h3>
        <p>{{ __('Dice is an instant game of chance. You choose a target number and whether the roll must land under or over it. Every roll is a number from 0.00 to 99.99, and you win when it lands on your side of the target.') }}</p>

        <h3>{{ __('How to play') }}</h3>
        <ol>
            <li>{{ __('Enter your stake.') }}</li>
            <li>{!! __('Move the slider to set the target, and choose <strong>Under</strong> or <strong>Over</strong>.') !!}</li>
            <li>{!! __('The win chance and the multiplier update as you go. Press <strong>Roll</strong>.') !!}</li>
            <li>{{ __('The result is shown at once. A winning roll pays your stake multiplied by the multiplier shown.') }}</li>
        </ol>

        <h3>{{ __('Win chance and payout') }}</h3>
        <ul>
            <li>{!! __('<strong>Under</strong> wins when the roll is lower than the target: the win chance is the target, in percent.') !!}</li>
            <li>{!! __('<strong>Over</strong> wins when the roll is equal to or higher than the target: the win chance is 100 minus the target.') !!}</li>
            <li>{!! __('The win chance can be set from :min to :max.', ['min' => '<span data-rule="min-chance"></span>', 'max' => '<span data-rule="max-chance"></span>']) !!}</li>
            <li>{!! __('The multiplier is :points divided by the win chance, rounded down to four decimals. At a 50% chance it is :half; at the lowest chance it reaches :top.', ['points' => '<span data-rule="rtp-points"></span>', 'half' => '<span data-rule="mult-50"></span>', 'top' => '<span data-rule="mult-max"></span>']) !!}</li>
            <li>{{ __('The win includes your stake. A losing roll loses the stake.') }}</li>
        </ul>

        <h3>{{ __('Return to player') }}</h3>
        <p>{!! __('The theoretical return to player (RTP) is :rtp for every target and direction. RTP is a long-term average over a very large number of rolls; the result of a single session can be well above or below it.', ['rtp' => '<span data-rule="rtp"></span>']) !!}</p>

        <h3>{{ __('Bet limits') }}</h3>
        <p data-rule="limits">{{ __('Your casino sets the minimum and maximum bet and the maximum win. A bet outside them is declined, with the reason.') }}</p>

        <h3>{{ __('Provably fair') }}</h3>
        <p>{!! __('Every roll is generated from the server seed, your client seed and the bet\'s number (nonce). The server seed\'s SHA-256 hash is fixed before you bet, and the details of your last roll are shown under the history. Once the seed is revealed, any roll can be verified independently at :url.', ['url' => '<span class="muted">'.e(url('/v1/fairness/dice')).'</span>']) !!}</p>

        <h3>{{ __('Malfunction') }}</h3>
        <ul>
            <li>{{ __('A bet is accepted only once your casino has confirmed its stake. If the stake cannot be confirmed, the bet is cancelled and any amount taken for it is returned.') }}</li>
            <li>{{ __('If a win cannot be paid to your casino account at once, it is sent again automatically.') }}</li>
            <li>{!! __('Every bet is settled on the game server. If the screen ever differs from the server\'s record, the server\'s record applies.') !!}</li>
        </ul>
    </div>
</dialog>

<script type="module">
    import { createGameBridge } from @json(asset('js/orange/bridge.js').'?v='.filemtime(public_path('js/orange/bridge.js')));

    const RTP = @json($rtp ?? '0.9900');
    // A settled bet to play back (the admin panel's replay): null in play.
    const REPLAY = @json($replay ?? null);
    const MIN_CHANCE = @json($config['min_chance'] ?? '0.01');
    const MAX_CHANCE = @json($config['max_chance'] ?? '98.00');
    // Operators embed this page directly (relay play); Orange's host pages do from our own origin.
    const allowedOrigins = [...@json($allowedOrigins), window.location.origin];

    const $ = (id) => document.getElementById(id);
    let direction = 'under';
    let currency = '';
    let limits = null; // the player's own (player_info.limits), for the rules
    let amountTouched = false; // the player typed a stake: the default bet no longer moves it
    let rolling = false;

    // Integer arithmetic in hundredths so the page shows exactly what the server pays.
    const hundredths = (s) => Math.round(parseFloat(s) * 100);
    const fmt = (h) => (h / 100).toFixed(2);
    // Money is always shown with two decimals ("701.14000000" → "701.14", "10" → "10.00");
    // the extra digits are cut, never rounded up past what the player has.
    function money(value) {
        if (value === null || value === undefined || value === '') return '';
        const m = /^(-?\d+)(?:\.(\d*))?$/.exec(String(value).trim());
        if (!m) return Number.isFinite(Number(value)) ? Number(value).toFixed(2) : String(value);
        return `${m[1]}.${((m[2] || '') + '00').slice(0, 2)}`;
    }
    function chanceH() {
        const t = hundredths($('target').value);
        return direction === 'under' ? t : 10000 - t;
    }
    function multiplier(ch) {
        // floor4(rtp * 100 / chance), as DiceEngine computes it.
        return (Math.floor((parseFloat(RTP) * 100 / (ch / 100)) * 10000 + 1e-7) / 10000).toFixed(4);
    }

    function render() {
        const t = hundredths($('target').value);
        const ch = chanceH();
        const valid = ch >= hundredths(MIN_CHANCE) && ch <= hundredths(MAX_CHANCE);
        $('targetOut').textContent = fmt(t);
        $('chanceOut').textContent = fmt(ch) + '%';
        $('multOut').textContent = valid ? multiplier(ch) + '×' : '—';
        const zone = $('zone');
        zone.style.left = direction === 'under' ? '0' : (t / 100) + '%';
        zone.style.width = (ch / 100) + '%';
        $('under').setAttribute('aria-pressed', String(direction === 'under'));
        $('over').setAttribute('aria-pressed', String(direction === 'over'));
        $('roll-btn').disabled = rolling || !valid || (!REPLAY && bridge.parentOrigin === null);
        return valid;
    }

    function setStatus(text, error = false) {
        $('status').textContent = text;
        $('status').className = 'status' + (error ? ' err' : '');
    }

    const bridge = createGameBridge({
        allowedOrigins,
        onMessage(type, payload) {
            if (type === 'player_info') {
                currency = payload.currency || '';
                limits = payload.limits ?? null;
                // The casino's default bet, until the player types a stake.
                if (!amountTouched && Number(limits?.default_bet) > 0) $('amount').value = money(limits.default_bet);
                $('balance').textContent = payload.balance ? `${money(payload.balance)} ${currency}` : currency;
                setStatus(__('Ready.'));
            } else if (type === 'balance_update') {
                $('balance').textContent = `${money(payload.balance)} ${currency}`.trim();
            } else if (type === 'bet_placed_result') {
                rolling = false;
                if (!payload.success) {
                    setStatus(__('Bet not placed: :error', { error: payload.error || __('unknown error') }), true);
                } else if (payload.outcome) {
                    const won = payload.outcome.win === true;
                    $('roll').textContent = payload.outcome.roll;
                    $('roll').className = 'roll ' + (won ? 'win' : 'loss');
                    $('verdict').textContent = won ? __('Won :amount :currency', { amount: money(payload.payout_amount), currency }) : __('No win this time');
                    const chip = document.createElement('span');
                    chip.className = won ? 'win' : 'loss';
                    chip.textContent = payload.outcome.roll;
                    $('history').prepend(chip);
                    while ($('history').children.length > 12) $('history').lastChild.remove();
                    if (payload.fairness) {
                        $('fair').textContent = __('Server seed hash :hash · client seed :seed · nonce :nonce', { hash: payload.fairness.server_seed_hash, seed: payload.fairness.client_seed, nonce: payload.fairness.nonce });
                    }
                    // Only the casino wallet's own figure, with any win paid in. Without one, ask
                    // for it (balance_update) rather than show a stale or worked-out balance.
                    if (payload.player_balance) {
                        $('balance').textContent = `${money(payload.player_balance)} ${currency}`;
                    } else {
                        $('balance').textContent = `— ${currency}`.trim();
                        try { bridge.send('refresh_balance'); } catch (_) { /* an old cached bridge.js */ }
                    }
                    setStatus('');
                }
                render();
            }
        },
    });

    // ---- Rules: the dialog's figures come from this game's own settings and the player's limits.
    function fillRules() {
        const set = (key, text) => document.querySelectorAll(`[data-rule="${key}"]`).forEach((node) => { node.textContent = text; });
        const times = (h) => `${Number(multiplier(h)).toLocaleString('en', { maximumFractionDigits: 4 })}×`;
        const rtpPct = parseFloat(RTP) * 100;
        set('rtp', `${rtpPct.toFixed(2)}%`);
        set('rtp-points', String(Number(rtpPct.toFixed(2))));
        set('min-chance', `${MIN_CHANCE}%`);
        set('max-chance', `${MAX_CHANCE}%`);
        set('mult-50', times(5000));
        set('mult-max', times(hundredths(MIN_CHANCE)));
        // "100000.00" → "100,000.00": a limit reads at a glance.
        const grouped = (v) => money(v).replace(/^(-?\d+)/, (n) => n.replace(/\B(?=(\d{3})+$)/g, ','));
        const part = (label, v) => (v ? `${label} ${grouped(v)} ${currency}`.trim() : null);
        const parts = limits ? [part(__('minimum bet'), limits.min_bet), part(__('maximum bet'), limits.max_bet), part(__('maximum win'), limits.max_win)].filter(Boolean) : [];
        if (parts.length) set('limits', __('Your limits: :limits. A bet outside them is declined, with the reason.', { limits: parts.join(' · ') }));
    }
    $('rules-btn').addEventListener('click', () => { fillRules(); $('rules').showModal(); });
    $('rules-close').addEventListener('click', () => $('rules').close());
    // A click on the backdrop (outside the dialog's box) closes it too.
    $('rules').addEventListener('click', (e) => { if (e.target === $('rules')) $('rules').close(); });

    $('target').addEventListener('input', render);
    // Stakes have two decimals: typing stops at the second, and the field settles on "0.00" form.
    $('amount').addEventListener('input', () => {
        amountTouched = true;
        const v = $('amount').value;
        const cut = v.replace(/[^\d.]/g, '').replace(/^(\d*\.\d{2})\d+$/, '$1');
        if (cut !== v) $('amount').value = cut;
    });
    $('amount').addEventListener('change', () => {
        if (parseFloat($('amount').value) > 0) $('amount').value = money($('amount').value);
    });
    $('under').addEventListener('click', () => { direction = 'under'; render(); });
    $('over').addEventListener('click', () => { direction = 'over'; render(); });
    $('roll-btn').addEventListener('click', () => {
        if (REPLAY) return replayRoll();
        if (!render()) return;
        rolling = true;
        render();
        setStatus(__('Rolling…'));
        bridge.send('place_bet', { amount: money($('amount').value), params: { target: fmt(hundredths($('target').value)), direction } });
    });

    // ---- Replay mode (the admin panel, BetReplayController): a settled bet played back from its
    // stored result, with the page's own visuals. No casino, no wallet, no new bet.
    function replayRoll() {
        if (rolling) return;
        rolling = true;
        render();
        const o = REPLAY.outcome ?? {};
        const won = o.win === true;
        $('balance').textContent = REPLAY.balance_before ? `${money(REPLAY.balance_before)} ${currency}` : `— ${currency}`.trim();
        $('verdict').textContent = __('Rolling…');
        $('roll').className = 'roll spinning';
        const started = performance.now();
        const spin = (now) => {
            if (now - started < 900) {
                $('roll').textContent = (Math.random() * 99.99).toFixed(2).padStart(5, '0');
                requestAnimationFrame(spin);
                return;
            }
            $('roll').textContent = o.roll ?? '—';
            $('roll').className = 'roll ' + (won ? 'win' : 'loss');
            $('verdict').textContent = won ? __('Won :amount :currency', { amount: money(REPLAY.payout_amount), currency }) : __('No win this time');
            const chip = document.createElement('span');
            chip.className = won ? 'win' : 'loss';
            chip.textContent = o.roll ?? '—';
            $('history').prepend(chip);
            while ($('history').children.length > 12) $('history').lastChild.remove();
            if (REPLAY.balance_after) $('balance').textContent = `${money(REPLAY.balance_after)} ${currency}`;
            rolling = false;
            render();
            window.parent?.postMessage({ type: 'replay_done', bet: REPLAY.id }, location.origin);
        };
        requestAnimationFrame(spin);
    }

    if (REPLAY) {
        const p = REPLAY.params ?? {};
        currency = REPLAY.currency ?? '';
        direction = p.direction === 'over' ? 'over' : 'under';
        $('target').value = p.target ?? '50.00';
        $('amount').value = money(REPLAY.amount);
        for (const id of ['target', 'amount', 'under', 'over']) $(id).disabled = true;
        $('roll-btn').textContent = __('Replay the roll');
        $('balance').textContent = REPLAY.balance_before ? `${money(REPLAY.balance_before)} ${currency}` : currency;
        const f = REPLAY.fairness ?? {};
        if (f.server_seed_hash) $('fair').textContent = __('Server seed hash :hash · client seed :seed · nonce :nonce', { hash: f.server_seed_hash, seed: f.client_seed, nonce: f.nonce });
        render();
        // The multiplier the bet was paid at (the game's RTP may have changed since).
        if (REPLAY.outcome?.payout_multiplier) $('multOut').textContent = `${REPLAY.outcome.payout_multiplier}×`;
        setStatus(__('Replay of bet #:id.', { id: REPLAY.id }));
        window.addEventListener('message', (e) => {
            if (e.origin === location.origin && e.source === window.parent && e.data?.type === 'replay_play') replayRoll();
        });
        if (REPLAY.autoplay) setTimeout(replayRoll, 600);
    } else {
        render();
        if (window.parent === window) {
            setStatus(__('Open Dice from your casino to play.'), true);
        } else {
            bridge.ready();
        }
    }
</script>
</body>
</html>

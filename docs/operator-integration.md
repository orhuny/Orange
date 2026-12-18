# Orange — Operator Integration Guide

Audience: 3rd-party operators integrating Orange's crash-game provider into their own platform.

This document describes everything you need to consume the Orange API, embed the game UI, and keep your wallet in sync with bet/cashout settlement.

---

## 1. What Orange gives you

When your operator is onboarded, Orange provisions:

| Item | Format | Purpose |
|---|---|---|
| `operator_id` | UUID v7 | Identifies your operator (sent as `X-Operator-Id`) |
| `api_secret` | 64-char random string | HMAC-SHA256 signing key. **Never expose client-side.** |
| `base_url` | URL | Orange host root, e.g. `https://api.orange.example` |
| `reverb_host` | hostname | Reverb WebSocket host |
| `reverb_port` | int | Reverb WebSocket port |
| `reverb_app_key` | string | Reverb app key (public, embedded in JS) |

You receive these by secure channel during onboarding. Store the secret in your operator-side server config (`.env` or secret manager), never in client code.

---

## 2. Architecture at a glance

```
┌──────────────────────────────────┐                ┌───────────────────────┐
│  Your operator platform          │  HMAC POST     │  Orange provider      │
│                                  │ ─────────────► │                       │
│  · Wallet ledger (your DB)       │                │  REST API  /v1/*      │
│  · Player auth (your IdP)        │ ◄───────────── │  Reverb    :8090      │
│  · Server signs every request    │  Reverb WS     │  Round engine         │
│  · Browser renders iframe        │  (public)      │                       │
└──────────────────────────────────┘                └───────────────────────┘
              │                                             ▲
              │ iframe + postMessage bridge                 │
              ▼                                             │
        Player browser ◄──── Reverb WebSocket (direct, public) ────┘
```

Three integration surfaces:
1. **REST** — your server places/settles bets (HMAC-signed).
2. **WebSocket** — your browser (or server) listens to round events.
3. **Iframe** — embed `/crash` for the game UI; controls postMessage their intent to your page, which signs and forwards via REST.

---

## 3. HMAC signature

Every mutating REST call carries four headers. Three are computed; one is replay protection.

| Header | Value |
|---|---|
| `X-Operator-Id` | Your operator UUID |
| `X-Timestamp` | Unix seconds, ±30 s window |
| `X-Signature` | HMAC-SHA256 hex (lowercase, 64 chars) of the message below |
| `Idempotency-Key` | Fresh UUID per request (`<= 128 chars`) |

**Message format** (literal `\n` newlines, no trailing newline):

```
METHOD\nPATH\nBODY\nTIMESTAMP
```

- `METHOD` — uppercase (`POST`)
- `PATH` — request path with leading slash and api prefix, e.g. `/v1/bets`. The `api/` prefix is **not** included because Orange routes mount under `/v1/...`.
- `BODY` — raw request body bytes exactly as transmitted. Empty string `""` if no body.
- `TIMESTAMP` — the same integer you put in `X-Timestamp`.

Pseudo-code:

```php
$message = "POST\n/v1/bets\n" . $json . "\n" . $timestamp;
$signature = hash_hmac('sha256', $message, $apiSecret);
```

```js
// Node 18+
import crypto from 'crypto';
const message = `POST\n/v1/bets\n${body}\n${timestamp}`;
const signature = crypto.createHmac('sha256', apiSecret).update(message).digest('hex');
```

**Common pitfalls**

- Lowercase the hex output (`hex` in Node and `hash_hmac` PHP already do this).
- Use the **exact** bytes you send as body. Don't re-stringify after signing.
- The `api_secret` Orange gives you is plaintext. If you ever read it from a DB column with an encrypted cast, you must read through the model accessor (which decrypts), not the raw column.

---

## 4. REST API

Base URL: `{base_url}/v1`

### `POST /v1/bets` — place a bet

Auth: HMAC + Idempotency

**Request**

```json
{
    "round_uuid": "9e3a2c20-7d14-4d1a-9b8b-9d7c6e4d2c01",
    "player_external_id": "your-player-id-or-uuid",
    "amount": "10.00000000",
    "currency": "EUR",
    "auto_cashout_at": 1.75
}
```

- `round_uuid` — must be the UUID of a round currently in the `betting` state (you learn this via the WebSocket — see §5).
- `player_external_id` — your internal player identifier. Orange stores it as-is.
- `amount` — decimal string (Orange uses bcmath internally for money — pass it as a string to avoid float drift).
- `currency` — 3-letter code, must match what you've configured per operator.
- `auto_cashout_at` — optional. If set ≥ 1.01, Orange will auto-settle the bet when the multiplier first reaches that value.

**Responses**

- `201 Created`

```json
{
    "bet_id": 42,
    "status": "placed",
    "round_uuid": "9e3a2c20-7d14-4d1a-9b8b-9d7c6e4d2c01",
    "amount": "10.00000000",
    "currency": "EUR",
    "wallet_tx_id": "tx_abc123"
}
```

- `401 unauthorized` — signature/timestamp/operator problem (see §7)
- `402 insufficient_funds` — operator wallet rejected (when wallet callbacks are wired)
- `404 unknown_round` — `round_uuid` doesn't exist
- `409 betting_closed` — round has moved past the betting window
- `409 idempotency_conflict` — same `Idempotency-Key` already used with a different body
- `422` — validation error (amount ≤ 0, currency wrong size, etc.)

### `POST /v1/bets/{bet_id}/cashout` — cash out a placed bet

Auth: HMAC + Idempotency. Request body is empty.

**Responses**

- `200 OK`

```json
{
    "cashout_id": 99,
    "bet_id": 42,
    "multiplier": 1.85,
    "payout_amount": "18.50000000",
    "cashed_out_at": "2026-05-16T12:00:00+00:00",
    "is_auto": false
}
```

- `404 bet_not_found` — bet does not belong to your operator
- `409 already_cashed_out` / `409 already_settled` — bet was already settled (auto or manual)
- `409 round_not_running` — round has crashed or has not started yet

### `POST /v1/fairness/verify` — public verification (no HMAC)

Anyone can reproduce a round's crash point from the seed reveal. Useful for player-facing "verify" buttons.

```json
{
    "server_seed": "...",
    "client_seed": "...",
    "nonce": 1,
    "expected_server_seed_hash": "<optional 64-char hex>",
    "house_edge": 0.03
}
```

Pass the game's `house_edge` (`0.03` for the standard crash game). Without it the default edge is
used, which gives a different crash point for a game configured with another edge.

Returns the computed crash point and the seed hash for cross-check. No auth.

### `POST /v1/ping` — health check

HMAC-signed. Echoes back your payload. Use this in your CI / monitoring to validate the signing setup end-to-end.

---

## 5. WebSocket — Reverb / Pusher protocol

Orange broadcasts every round transition via Laravel Reverb, which speaks the Pusher protocol. You can use **pusher-js** directly (no Laravel Echo needed) or any Pusher-compatible client.

### Connection

```js
import Pusher from 'pusher-js';   // or <script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>

const pusher = new Pusher('YOUR_REVERB_APP_KEY', {
    wsHost:   'reverb.orange.example',
    wsPort:   8090,
    wssPort:  8090,
    forceTLS: true,                    // false for local dev
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
    cluster: 'mt1',                    // ignored by Reverb but required by pusher-js
});

const channel = pusher.subscribe('crash');   // public, no auth signing required
```

### Channels

| Channel | Auth | Notes |
|---|---|---|
| `crash` | public | All round-lifecycle events for the original crash game (code `crash`) only; other crash games (e.g. `lucky-duck`) are on their `game.{code}` channel alone (`games.legacy_channel_games`) |
| `round.{round_uuid}` | public | Same events, scoped to one round (subscribe if you only care about one) |
| `game.{code}` | public | Same events for one game, e.g. `game.crash`, `game.lucky-duck` (every round-based game has one; Orange's `/crash` page listens here) |

### Events

All events fire on both channels above.

| Event | Payload | When |
|---|---|---|
| `round.betting_opened` | `{ round_uuid, server_seed_hash, nonce, betting_opened_at, betting_seconds }` | Betting window starts |
| `round.started` | `{ round_uuid, growth_rate }` | Round leaves betting → goes to `running` |
| `round.tick` | `{ round_uuid, multiplier, elapsed_seconds }` | ~10 Hz multiplier updates |
| `round.crashed` | `{ round_uuid, crash_point }` | Round just imploded |
| `round.settled` | `{ round_uuid, server_seed, next_round_in_seconds }` | Seed revealed, round closed |
| `round.bets` | `{ round_uuid, bets: [{ id, player, amount, currency, multiplier, payout }] }` | (new) Bets were placed or cashed out. These are rows of the round's live bet list, shown to every player. `player` is the player's launch `username` if one was given, else `player_external_id`, masked either way (`o***t`, `1***5`). `multiplier` and `payout` are set once a bet cashes out. A tick's auto-cashouts come together, at most 30 rows a message. Safe to ignore |

Every round has its own server seed: its SHA-256 hash is published in `round.betting_opened`
(`server_seed_hash`, with `nonce`) and the seed itself in `round.settled`. A revealed seed never
decides another round. To verify a round, call `POST /v1/fairness/verify` with that round's
`server_seed`, the house client seed, its `nonce`, `expected_server_seed_hash` and the game's
`house_edge`.

**Important**: events use a dotted `broadcastAs` name (e.g. `round.tick`), so bind them as such:

```js
channel.bind('round.betting_opened', (data) => { /* enable place-bet UI */ });
channel.bind('round.tick',           (data) => { /* update multiplier */ });
channel.bind('round.crashed',        (data) => { /* round over */ });
```

### Server-side listening

If your stack consumes Pusher events server-side (e.g. for analytics or auto-actions), use any Pusher-protocol server client. Orange's Reverb does not gate the `crash` channel, so no auth signing is needed on these subscriptions.

---

## 6. Iframe embed

Orange ships a fully-rendered crash game page at `/crash` that you embed in your operator UI.

### Step 1 — Operator origin allow-listed

Send Orange the origin(s) you'll iframe from (`https://operator.example.com`, plus any staging hosts). Orange adds them to `EMBED_ALLOWED_ORIGINS`. The page sets `Content-Security-Policy: frame-ancestors 'self' <your-origins>` so browsers permit embedding.

### Step 2 — Embed the iframe

```html
<iframe
    src="https://api.orange.example/crash"
    allow="autoplay; fullscreen"
    allowfullscreen
    width="100%" height="720"
    style="border:0;">
</iframe>
```

`allowfullscreen` is required so the in-iframe fullscreen toggle works.

**Language.** Add `?lang=` to any game page you embed (`/crash?lang=tr`,
`/games/slot?game=sugar-orchard&lang=tr`, `/games/dice?lang=tr`) to show it, rules included,
in your player's language. Supported: `en` (English, the default) and `tr` (Turkish).
`tr-TR`, `TR` and `tur` also work. A language Orange doesn't offer yet shows English.

### Step 3 — postMessage bridge

The iframe carries a slim **operator HUD** at the bottom (stake input, Place Bet / Cash Out buttons, +/− steppers). Those buttons do **not** call Orange directly — they postMessage their intent to your parent page, which signs and forwards via REST.

#### Messages **iframe → parent**

| `type` | `payload` | When |
|---|---|---|
| `embed_ready` | `{ home? }` | Iframe finished loading and is ready to receive `player_info`. `home: true` advertises an in-game Lobby button. The host enables the control by sending `player_info.home: true`. |
| `place_bet` | `{ amount, auto_cashout_at, round_uuid, slot? }` | User clicked Place Bet in the iframe. `slot` (0 or 1) only when your `player_info` said `bet_slots: 2`. A bet placed while a round is in the air waits in the game (the player can cancel it) and is sent when the next round's betting opens |
| `cashout` | `{ bet_id }` | User clicked Cash Out in the iframe |
| `enter_fullscreen` | `{}` | User clicked the fullscreen toggle |
| `exit_fullscreen` | `{}` | User clicked the toggle while in fullscreen |
| `launch_game` | `{ code, name }` | (new, informational) The player opened another game from the lobby: its code and the name players see (for your page's title) |
| `back_to_lobby` | `{}` | (new, informational) The player left a game for the lobby, or asked to leave it (the game's Lobby button) |
| `bet_history` | `{}` | (new, optional) The player opened My bets. Sent only if your `player_info` said `bet_history: true` |
| `session_expired` | `{ reason }` | (new, direct play only, informational) Orange's host page ended the play session: `reason` is `"idle"` after the idle timeout, `"expired"` when the session is no longer accepted. The page shows a notice. Close the game or launch it again |
| `refresh_balance` | `{}` | (new, recommended) The game saw a win whose payment it has no balance for: a crash cash-out (yours or its auto cash-out), or an instant bet whose result had no `player_balance`. Once your wallet has the win, answer with `balance_update` carrying the new balance. Without an answer, the game keeps showing the balance from before the win until your next message |

#### Messages **parent → iframe**

| `type` | `payload` | Purpose |
|---|---|---|
| `player_info` | `{ id, username, currency, balance, bet_history?, bet_slots?, home?, limits?, adult_content? }` | Identify the logged-in player to the iframe HUD. `bet_history: true` (optional) shows the My bets button; only send it if you answer `bet_history`. `bet_slots: 2` (optional) offers a second bet per round, see below. `home: true` (optional) shows the game's Lobby button (in a crash game, labelled, at the left of the bet bar), which sends `back_to_lobby`. `limits` (optional): `{ min_bet, max_bet, max_win, default_bet? }`, decimal strings or `null` for none, the player's limits for their currency; the HUD keeps stakes within them and the game's Rules show them (without it, Rules say the casino sets the limits). `default_bet` (optional) is the stake the game starts at, until the player changes it; a slot starts on its nearest bet step at or below it. Without it the game's own start applies. `GET /v1/games` gives it per currency. `adult_content: true` (optional) shows the game's 18+ art, as the `adult_content` key below; Orange's own pages send it when that key is on |
| `round_state` | `{ phase, round_uuid }` | Sync state machine — phase ∈ `waiting`/`betting`/`running`/`crashed` |
| `bet_placed_result` | `{ success, bet_id, round_uuid, amount, auto_cashout_at, player_balance, error?, error_message?, slot? }` | Echo of your `/v1/bets` response, with the `slot` its `place_bet` named |
| `cashout_result` | `{ success, bet_id, multiplier?, payout?, is_auto?, player_balance, error?, error_message? }` | Echo of your `/v1/bets/{id}/cashout` response. A `409 already_settled` with `bet_status: "won"` carries the cash-out in `cashout`: send that as a success (`is_auto: true` when its auto cash-out did it). The HUD also learns of the player's own cash-outs from the round's live bet list, so an auto cash-out shows even if you send nothing |
| `auto_cashout_fired` | `{ multiplier, threshold }` | Tell the iframe HUD that auto-cashout has been triggered server-side |
| `fullscreen_state` | `{ active: bool }` | Sync the iframe's fullscreen icon state |
| `balance_update` | `{ balance }` | The player's balance changed outside a bet answer: a win paid in (the answer to `refresh_balance`), a deposit, a withdrawal. A decimal string, as your wallet holds it. A slot shows it once the spin on screen has finished |
| `bet_history_result` | `{ success, bets?, error? }` | (new, optional) Answer to `bet_history`: the player's latest bets on this game, newest first, each `{ bet_id, placed_at, amount, currency, status, multiplier, payout_amount, round_id, round_uuid, crash_point }`. `multiplier` is the cash-out multiplier (won bets only). `crash_point` is `null` until the round is over. Optional on any game:<br>• `game_type`<br>• `details`: for slots, `{ mode, bet, win_x, free_spins, max_win }`; the slot's History shows them<br>• `fairness`: `{ server_seed_hash, client_seed, nonce }` for instant games<br>In direct play Orange's host page sends all of these |

**Two bets a round (optional).** Like Aviator, the HUD can hold a second bet, with its own stake,
auto-cashout and AUTO BET. It only offers one if your `player_info` says `bet_slots: 2`, and
then your page must:
- handle two `place_bet` calls in the same round, each its own `/v1/bets` call with its own
  idempotency key;
- put the `slot` from each `place_bet` into its `bet_placed_result`. The two calls can answer in
  either order, and the slot is how the HUD tells them apart. Without it, results are matched in
  the order the bets were sent.

`cashout_result` already names its `bet_id`; with two bets, also send `bet_id` with a failed
cashout and with `auto_cashout_fired`. Orange's own `/play/{code}` and `/lobby` pages do all of
this.

The recent-crashes rail needs nothing from you. Each chip opens that round's details (seeds,
HMAC and the result worked out from them) from the public `GET /v1/rounds/{uuid}`.

**Security**

- Parent: verify `event.origin === ORANGE_BASE_URL` before processing any message.
- Iframe: only accepts postMessage from origins listed in `embed.allowed_origins`. Anything else is dropped.
- The operator secret never crosses to the iframe. Iframe sends intents only.

#### Minimal parent-side wiring

```js
const ORANGE_ORIGIN = 'https://api.orange.example';
const iframe = document.getElementById('game-frame');

window.addEventListener('message', async (event) => {
    if (event.origin !== ORANGE_ORIGIN) return;
    const { type, payload } = event.data || {};

    switch (type) {
        case 'embed_ready':
            iframe.contentWindow.postMessage({
                type: 'player_info',
                payload: { id: currentPlayer.id, username: currentPlayer.username, currency: 'EUR', balance: '2500.00' },
            }, ORANGE_ORIGIN);
            break;

        case 'place_bet':
            const betRes = await yourServer.placeBet(payload);   // server signs and POSTs /v1/bets
            iframe.contentWindow.postMessage({
                type: 'bet_placed_result',
                payload: betRes,
            }, ORANGE_ORIGIN);
            break;

        case 'cashout':
            const coRes = await yourServer.cashoutBet(payload.bet_id);
            iframe.contentWindow.postMessage({
                type: 'cashout_result',
                payload: coRes,
            }, ORANGE_ORIGIN);
            break;
    }
});
```

---

## 7. Error codes

All errors return JSON `{ "error": "<machine_code>", "reason": "<more_detail>"? }`.

### Signature middleware (401)

| `reason` | Meaning | Fix |
|---|---|---|
| `missing_signature_headers` | One of the 4 headers absent | Add all four |
| `invalid_timestamp` | Header isn't a positive integer | Send Unix seconds, not ISO |
| `timestamp_outside_window` | Client/server clocks differ > 30 s | Sync NTP or recompute timestamp closer to send time |
| `unknown_operator` | `X-Operator-Id` not in DB | Use the UUID Orange gave you |
| `operator_inactive` | Operator suspended | Contact Orange |
| `signature_mismatch` | HMAC didn't verify | See §3 pitfalls; usually wrong secret or wrong path/body |
| `replay_detected` | Same (operator+timestamp+signature) seen twice | Don't retry the exact same request; generate a fresh `Idempotency-Key` |

### Bet placement (4xx)

| Code | `error` | Notes |
|---|---|---|
| 404 | `unknown_round` | Wrong / expired `round_uuid` |
| 409 | `betting_closed` | Window already shut |
| 409 | `idempotency_conflict` | Reused key with different body |
| 403 | `game_not_enabled` | The game is switched off for your operator |
| 409 | `game_unavailable` | The game is disabled or in maintenance |
| 422 | `currency_not_supported` | The game has limits configured, but none for this currency |
| 422 | `bet_below_min` / `bet_above_max` | Outside the per-currency limits; `limit` holds the bound. A stake must also stay below the max win |
| 422 | (validation) | Inspect `errors` field. `amount` must be a plain decimal (`"1.50"`; no exponent or sign) |

Every 4xx above means **no bet was placed and no debit was sent**, so it is safe to refund the stake on your side.

### Cashout (4xx)

| Code | `error` | Notes |
|---|---|---|
| 404 | `bet_not_found` | Either no such bet, or it belongs to another operator |
| 409 | `already_cashed_out` | Cashout was already processed |
| 409 | `already_settled` | Round already finalised (won/lost) |
| 409 | `round_not_running` | Cashout outside the running window |

---

## 8. What you must implement on the operator side

- [ ] **Server-side signer**. A small helper that computes the HMAC for every outbound REST call. Keep `api_secret` out of client bundles.
- [ ] **Wallet ledger**. Debit on `/v1/bets` success, credit on `/v1/bets/{id}/cashout` success. Treat amounts as decimal strings end-to-end; use bcmath / `bignumber.js` / equivalent — never floats.
- [ ] **Idempotency** — generate a fresh UUID per request. If you retry a failed request, **reuse the same key** so Orange returns the same response (instead of placing a duplicate bet).
- [ ] **Idempotent wallet callbacks** — Orange may send a wallet call again with the same `tx_id`:
  - credits and rollbacks are retried until you acknowledge them;
  - a direct-play debit that couldn't be delivered is sent once more.

  Apply each `tx_id` at most once, and answer a repeat with the first answer.
- [ ] **Round state tracking** — subscribe to the `crash` channel from the browser (and ideally also server-side) so you know which `round_uuid` is currently in `betting` state when the user clicks Place Bet.
- [ ] **postMessage bridge** between iframe and parent (see §6).
- [ ] **Fullscreen support** — `allow="fullscreen"` and `allowfullscreen` on the iframe, plus handle `enter_fullscreen`/`exit_fullscreen` messages.
- [ ] **Error UX** — surface `error_message` from any 4xx response (e.g. show "round closed" to the user when `betting_closed` comes back).
- [ ] **Reconciliation** — on cashout success, the `payout_amount` in the response is authoritative. Credit your wallet with that exact value (it may differ from `amount × multiplier` due to rounding).
- [ ] **Currency** — your operator config tells Orange which currency code(s) you accept. Sending a mismatched currency returns a 422.

---

## 9. Testing checklist

Before going live, run through:

1. **Signing**: call `POST /v1/ping` with a sample payload, verify `201` with the echoed body.
2. **Clock skew**: shift your server clock by 60 s and confirm `timestamp_outside_window`.
3. **Wrong secret**: change one char of `api_secret` and confirm `signature_mismatch`.
4. **Replay**: send the same signed request twice without a fresh idempotency key — confirm `replay_detected`.
5. **Place + cashout happy path**: connect to WS, wait for `betting_opened`, place a bet, wait for `round.started`, send cashout before `round.crashed`. Confirm wallet ledger matches the returned `payout_amount`.
6. **Round-crashed loss**: place a bet, do NOT cashout, wait for `round.crashed`. Confirm your local debit stays (no payout).
7. **Auto cashout**: place a bet with `auto_cashout_at: 1.20`. Confirm server-side settlement when multiplier crosses 1.20.
8. **Iframe origin**: load the iframe from each origin you'll use (production + staging). Confirm no CSP `frame-ancestors` console error.
9. **Fullscreen**: toggle in/out, verify icon swap.
10. **postMessage**: inspect DevTools — only messages from `event.origin === <orange_base_url>` are accepted on your side.

A working reference operator is shipped in this repo at `../OrangeConsumer` — clone it, point `.env` at your Orange instance, and use it as a known-good baseline when debugging your own integration.

---

## 10. Sample reference flow (sequence)

```
Operator Browser                Operator Server               Orange API
─────────────────               ───────────────               ──────────
                       ─── WS ────────── subscribe 'crash' ────────────►
                       ◄────────── round.betting_opened ──────────────
[user clicks Place Bet inside iframe HUD]
       │
       ├── postMessage 'place_bet' ──►
                                       │
                                       ├── HMAC-sign POST /v1/bets ──►
                                       ◄──── 201 { bet_id: 42 } ─────
       ◄── postMessage 'bet_placed_result' ──┤
                       ◄────────── round.started ──────────────────────
                       ◄────────── round.tick (×N) ─────────────────────
[user clicks Cash Out at 1.85x]
       │
       ├── postMessage 'cashout' ──►
                                       │
                                       ├── HMAC-sign POST /bets/42/cashout ──►
                                       ◄── 200 { payout_amount: '18.50' } ──
       ◄── postMessage 'cashout_result' ──┤
                       ◄────────── round.settled ────────────────────────
```

---

## 11. Multi-game API

Everything above keeps working unchanged. The endpoints below are new and optional; they serve
every game, crash included.

### Signing GET requests and signature v2

- **Query strings are signed.** When a request has a query string, PATH in the signed message is
  the path plus `?` plus the query string, byte for byte as you send it:
  `GET\n/v1/games?currency=EUR\n\n1730000000`. Requests without a query string sign exactly as before.
- **Signature v2 (opt-in).** Send `X-Signature-Version: 2` and append `\n` + the `Idempotency-Key`
  to the signed message: `METHOD\nPATH\nBODY\nTIMESTAMP\nIDEMPOTENCY_KEY`. The key is then covered
  by the signature. Two *different* requests with the same method, path, body and timestamp
  second, such as two cashouts with empty bodies, are no longer rejected as `replay_detected`.
  Under v1 they are: give each request its own timestamp second, or switch to v2.

### `GET /v1/games` — your game catalogue

Lists the games enabled for your operator, ordered for display, with your effective limits per currency.

```json
{ "data": [
  { "code": "crash", "name": "DeepDive", "description": "Take the controls of a deep-sea submarine…",
    "type": "crash", "family": "round", "category": "crash",
    "thumbnail_url": null, "status": "active", "rtp": "0.9700",
    "currencies": "any", "limits": {}, "play_mode": "relay" },
  { "code": "dice", "name": "Dice", "description": "Dice is the purest test of nerve in the collection…",
    "type": "dice", "family": "instant", "category": "originals",
    "thumbnail_url": "https://…/storage/thumbs/dice.webp", "status": "active", "rtp": "0.9900",
    "currencies": "listed",
    "limits": { "EUR": { "min_bet": "0.10000000", "max_bet": "100.00000000", "max_win": "10000.00000000", "default_bet": "1.00000000" } },
    "play_mode": "direct" } ] }
```

- `description`: the game's catalogue text in English, for your game page or lobby, or `null`
  when there is none. Paragraphs are separated by a blank line (`\n\n`), and the first one stands
  on its own as a teaser. Plain text: escape it before you put it in HTML.
- `descriptions`: the same text in every language it is written in, by language code
  (`{ "en": "…", "tr": "…" }`). Use your player's language and fall back to `en`.
- `family`: `round` (shared rounds: crash), `instant` (resolved in one call: dice), or `session`
  (several steps: mines).
- `currencies: "any"` with empty `limits`: the game takes any currency without limits. With
  `"listed"`, only the currencies in `limits` are accepted.
- `status: "maintenance"`: listed, but bets and launches answer `409 game_unavailable`.
- `default_bet`: the stake the game starts at in that currency (yours if you set one, else the
  game's, always within the limits), or `null` for the game's own start. Pass it on in
  `player_info.limits`. It limits nothing.

### `POST /v1/games/{code}/launch` and `POST /v1/lobby/launch` — open a game or the lobby

```json
// request
{ "player_external_id": "12*3456", "currency": "EUR", "language": "tr",
  "return_url": "https://casino.example/games", "username": "orhuntest" }
// 201 (lobby: "lobby_url" instead of "play_url")
{ "launch_token": "lt_6vQ…", "play_url": "https://orange…/play/dice?token=lt_6vQ…",
  "expires_at": "2026-11-02T10:02:00+00:00" }
```

Open the URL in your iframe within `expires_at` (2 minutes). The token works **once**. In direct
play mode, Orange then debits and credits your wallet through the wallet callbacks of §8 for bets
the player places in the page. Those bets were not started by your backend, so your credit and
rollback handlers must accept them. Errors: `404 unknown_game`, `403 game_not_enabled`,
`409 game_unavailable`, `422 currency_not_supported`, `422` validation.

`language` (optional) is your player's language: the lobby, the games and their rules are shown
in it. Orange offers `en` (English) and `tr` (Turkish). Region forms and ISO 639-2 codes work too
(`tr-TR`, `tr_TR`, `TR`, `tur`). Without it, or with a language Orange doesn't offer yet, the
player gets your operator default (`config.language`, which Orange sets for you), else English.
Send it from the player's account settings on every launch: a player who changes language gets it
at the next launch.

`username` (optional) is the name your site shows the player. The game shows it in place of
`player_external_id`. Each launch updates it, and one without it keeps the last. Names over 64
characters are cut, never refused.

### `POST /v1/games/{code}/bets` — place a bet on any game (relay mode)

The same idempotency and wallet rules as `POST /v1/bets`.

- **Round games (crash).** `round_uuid` is optional: by default the bet goes on the round that is
  taking bets now. Player choices go in `params`, e.g. `{ "auto_cashout_at": "2.00" }`. The
  response has the same keys as `POST /v1/bets`, plus `game`. Cash out with
  `POST /v1/bets/{id}/cashout`.
- **Instant games (dice).** The bet resolves in the same call. The response carries the outcome,
  multiplier and payout (see the game's page in this guide).

```json
{ "player_external_id": "12*3456", "amount": "2.50", "currency": "EUR",
  "params": { "auto_cashout_at": "2.00" } }
```

Extra errors: `404 unknown_game`, `404 unknown_round` (the round isn't this game's), and
`422 invalid_params`.

### Fairness: `GET /v1/fairness/{code}` and `GET /v1/fairness/{code}/verify`

Public, no HMAC, 60 requests a minute per IP.

- `GET /v1/fairness/{code}` returns what a player needs to verify the game's outcomes: the
  algorithm, the game's house edge and, for crash, the public `house_client_seed`.
- `GET /v1/fairness/{code}/verify?server_seed=…&client_seed=…&nonce=…[&expected_server_seed_hash=…]`
  recomputes an outcome with the game's own parameters, so you don't need to pass `house_edge`.
  Games that are no longer offered stay verifiable. For crash, the answer also gives the steps:
  `hex` (the HMAC's first 13 hex digits), `decimal` (their value) and `instant_crash` (whether
  the first 8 hit the house edge).
- `GET /v1/rounds/{uuid}/bets` returns the round's live bet list (`round_uuid`, `state`, and `bets`
  as in `round.bets`, biggest stake first). Only bets that count are listed, not stakes that
  were declined or rolled back, and nobody's auto-cashout target is shown. The game page's
  All bets panel loads it when it joins a round late.
- `GET /v1/rounds/{uuid}` returns one round's details: `round_id`, `game`, `state`, its times,
  `result` (`{ crash_point }`, `null` while the round is live) and `fairness`
  (`server_seed_hash`, `server_seed`, `client_seed`, `nonce`, and `verification`, the outcome
  recomputed as by the verify endpoint above). `server_seed` and `verification` are `null` until
  the round settles. The game page's round details use this endpoint.

### Direct play: `/play/{code}`

Direct play is set up **per game** for your operator by Orange (play mode `direct`). Until it is,
the game is relay-only for you:
- launching it answers `403 direct_play_not_enabled`;
- the lobby doesn't list it;
- Orange never starts bets on it for you, so it never debits your wallet for them.

`GET /v1/games` shows each game's `play_mode`.

The `play_url` from a launch opens Orange's host page in your iframe. The page hosts the game,
and the game places bets through Orange's player API, authenticated by a play session that the
launch token was exchanged for. You don't relay any `place_bet` or `cashout` messages.

What you need:
- **Your origin allowed:** add it to your operator's `embed_origins` (Orange sets this in your
  operator configuration).
- **Rollbacks that may arrive before their debit.** If your answer to a debit doesn't reach
  Orange in time, Orange rolls the stake back about a minute later (`rollback:{bet_id}`). The
  rollback names the debit in `reference.debit_tx_id`. If you haven't seen that debit yet,
  acknowledge the rollback **and refuse that debit `tx_id` from then on**: it may still arrive
  late, and it must not take a stake that was already rolled back.
- **A wallet that accepts Orange-originated bets:** a direct bet's stake is debited
  synchronously, with `tx_id` = `bet:ps-…`, before the bet counts.
  - A 4xx from your wallet rejects the bet (`wallet_rejected`, with your error code passed to
    the game).
  - **Answer within 8 seconds.** The player is waiting.
  - **The debit may arrive twice.** If the first call fails early, Orange sends the debit once
    more with the **same `tx_id`**. That happens when your host can't be reached or a proxy
    answers 5xx. Apply a `tx_id` at most once, and answer a repeat with the first answer.
  - **No answer:** Orange waits at most 10 seconds in all. Then the game gets
    `503 wallet_unavailable` and the stake is rolled back (`rollback:{bet_id}`).

  Wins and refunds come as usual through `/wallet/credit` and `/wallet/rollback`. A dice or
  slot win's credit is sent before the bet is answered: **answer it within 5 seconds** too (see
  "The player's balance" below).
- **Optional:** answer the page's `embed_ready` with any message (for example
  `fullscreen_state`), so the page can forward `enter_fullscreen` / `exit_fullscreen` and
  `back_to_lobby` to you.
- **Recommended:** answer it with `player_info` carrying the player's current `balance` (a
  decimal string). Orange learns the balance only from its wallet calls. So after a deposit at
  your site, the game would otherwise show the balance from the player's last bet. Your figure
  is shown until a wallet call in this session reports a newer one. A `balance_update` from your
  page is used the same way.

Reloading the page keeps the session. A launch token can't be reused.

**Idle timeout.** A play session ends after **15 minutes** without a player request (a bet or
spin, opening a game, My bets), and in any case 4 hours after it started. The page then shows a
notice that the session timed out and sends you `session_expired` (`reason: "idle"`). To play
on, the player needs a new launch. Orange can change the idle time for your operator
(`session_idle_minutes`, see the configuration keys under "The lobby"), or turn it off (`0`) if
your site ends sessions itself.

The game page has a **My bets** list (the player's latest bets on that game). Orange's host
page serves it from the player API, so you don't need to do anything for it.

**The player's balance.** Your wallet is the system of record for the balance. Orange never
works a balance out itself, so the games only ever show a figure your wallet reported:
- **Every 2xx wallet answer must carry `balance_after`:** debits, credits and rollbacks alike.
  It is the player's balance right after that call. Orange records when each answer arrived,
  and the newest one is the balance the games show. An answer without a decimal
  `balance_after` gives the game no balance to show.
- **At launch (recommended): Orange asks your wallet.** If your operator configuration has
  `wallet_balance` on, Orange asks your wallet for the balance each time a game or the lobby
  opens: a server-to-server call, signed like the others. The game starts from your answer.
  This also covers a deposit made since the player's last bet.

  ```
  POST {callback_base_url}/wallet/balance
  { "player_external_id": "12*3456", "currency": "EUR" }
  → 200 { "balance": "250.00", "currency": "EUR" }
  ```

  - It moves no money and carries no `tx_id`; Orange may send it again.
  - **Answer within 2 seconds.** Without an answer in 3 seconds (or with a 4xx, or a balance in
    another currency), the game starts as below.
- **At launch, without `wallet_balance`:** the game shows the newest balance your wallet
  reported. If no wallet call has happened since the launch (for example, the player deposited
  in between), it shows your page's `player_info.balance` instead.
- **Dice and slots:** while the outcome plays, the game shows the `balance_after` of the stake's
  debit. The win's credit is sent before the bet is answered. Once the outcome has played, the
  game shows the credit's `balance_after`.
- **Crash:** a cash-out is paid from the queue. Orange's host page then asks the player API
  (`GET /play-api/balance`) until your wallet has answered for the win, usually within a
  second. The game then shows that answer's `balance_after`.
- **If your wallet doesn't answer a win in time,** the game keeps showing your last reported
  balance, without the win. The credit is retried from the queue, and the game shows the new
  balance once your wallet answers it (the page asks for about 12 seconds after each win; after
  that, the next bet brings it).

### The lobby: `/lobby`

`POST /v1/lobby/launch` returns a `lobby_url`; open it in your iframe.
- **Contents:** every game enabled for you, as tiles grouped by Orange's categories, with
  search, "Recent" (this player's last games) and "Popular" (your players' most played games
  over the last week). Games in maintenance are shown greyed out.
- **Playing:** a tile opens the game in the same iframe, with a "← Lobby" bar. Bets are direct
  play, as described above.
- **Bridge messages to your page:** `launch_game` `{ code, name }` when a game opens (show `name` as the game's title), and
  `back_to_lobby` when the player returns.

Look, embedding and the idle timeout are set on your operator configuration (flat keys):

| Key | Value |
|---|---|
| `embed_origins` | Your origins, comma-separated, e.g. `https://casino.example, https://m.casino.example` |
| `lobby_logo_url` | An `https://` image URL shown in the lobby header |
| `lobby_primary_color` / `lobby_accent_color` / `lobby_background_color` | `#rrggbb` colours |
| `session_idle_minutes` | Minutes without a player request before a play session ends (default 15, at most 1440; `0` = never). Applies to the lobby and to single games |
| `wallet_balance` | `1` once your wallet answers `POST /wallet/balance` (see "The player's balance"): Orange then asks it for the player's balance whenever a game or the lobby opens. Off by default |
| `adult_content` | `1` lets your players see 18+ art: in Tutti Frutti, on a big win (15× the bet or more), the two hostesses go topless, their nipples covered by star pasties. Off by default; leave it off wherever your licence, market or audience doesn't allow nudity |

Anything that isn't an `https://` URL or a `#rrggbb` colour is ignored, and the default is used.

### Dice (`code: dice`, instant)

Roll 0.00–99.99 and bet that the roll lands under or over a target.
- **Win chance:** T% for "under T", (100 − T)% for "over T". The game's range applies (by
  default 0.01%–98%).
- **Multiplier:** `floor4(rtp × 100 / chance)`, e.g. 1.9800 at 50%.

The bet resolves in the same call:

```json
// POST /v1/games/dice/bets
{ "player_external_id": "12*3456", "amount": "2.00", "currency": "EUR",
  "params": { "target": "50.00", "direction": "under" } }
// 201
{ "bet_id": 9123, "game": "dice", "status": "won", "amount": "2.00000000", "currency": "EUR",
  "multiplier": "1.9800", "payout_amount": "3.96000000",
  "outcome": { "roll": "44.30", "target": "50.00", "direction": "under", "win": true, "payout_multiplier": "1.9800" },
  "fairness": { "server_seed_hash": "…", "client_seed": "…", "nonce": 1 },
  "wallet_tx_id": "88121" }
```

Money flow:
1. The stake is debited **synchronously** (`tx_id = bet:{Idempotency-Key}`), and the roll
   happens only after your wallet accepts. If you took the stake yourself first, answer the
   same `tx_id` idempotently, as afq already does for crash.
2. A win is credited with `tx_id = payout:{bet_id}`, capped at the max win. The credit is
   sent **before Orange answers the bet** (within 5 seconds), so by the time your
   `/v1/games/{code}/bets` call returns, your wallet already has the win, and the
   `player_balance` you pass to the game can be your final balance. If your wallet doesn't
   answer the credit in time, Orange still answers the bet, and the credit is retried from the
   queue like any other.
3. A 4xx from your wallet means `402 wallet_rejected`, with your error code in `reason`; no
   roll. No answer means `503 wallet_unavailable`; the stake is rolled back with
   `rollback:{bet_id}`.
4. A `bet.settled` webhook follows every resolved bet:
   `{ bet_id, game, player_external_id, status, amount, currency, multiplier, payout_amount, outcome, settled_at }`.

**Fairness and seeds.** Each player has one seed pair for all instant games. Every bet uses the
next nonce, and the server seed stays secret (only its SHA-256 is shown) until the player
rotates the pair:
- `GET /v1/players/{external_id}/seeds` returns `{ server_seed_hash, client_seed, nonce, next_server_seed_hash }`.
  `next_server_seed_hash` commits to the server seed the *next* pair will use, before the player
  picks its client seed.
- `POST /v1/players/{external_id}/seeds/rotate` takes an optional `{ "client_seed": "…" }`.
  It returns `previous` (with the revealed `server_seed`) and `current`. While a bet on the
  pair is still settling, it answers `409 bets_in_progress`.

Verify a bet with
`GET /v1/fairness/dice/verify?server_seed=…&client_seed=…&nonce=…&target=…&direction=…&rtp=…`.
`rtp` is the one the bet was played with (it's in its `outcome`), so a later RTP change doesn't
affect it. Stakes have at most 8 decimals.
The algorithm is spelled out at `GET /v1/fairness/dice`.

**Embedding the page yourself (relay play).** Embed `/games/dice`. The page posts
`place_bet` with `{ amount, params: { target, direction } }`. Call
`POST /v1/games/dice/bets`, then answer `bet_placed_result` with `success: true` plus the
response's `status`, `outcome`, `multiplier`, `payout_amount`, `fairness` and the player's new
balance (`player_balance`), as your wallet holds it after the bet's credit (see "The player's
balance"). With direct play (`/play/dice`), Orange does all of this for you.

### Slots (`type: slot`, instant; e.g. `code: sugar-orchard`)

Each bet is one paid spin on a 6×5 grid.
- **Pays:** 8 or more of a symbol anywhere pay. Winning symbols burst, the rest fall, new ones drop in, and this repeats while there are wins (tumbles).
- **Free spins:** 4 or more scatters award free spins. In free spins, multiplier stars multiply each winning spin.

The spin, all its tumbles and every free spin it triggers resolve **in the same call**, exactly like a dice roll. Money moves the same way as for dice (below).

`params.mode` picks what the stake buys. The stake is what you send as `amount`:

| `mode` | `amount` | Plays |
|---|---|---|
| `base` (default) | the bet | one spin |
| `ante` | 1.25 × the bet | one spin, free spins about 1.75× as often |
| `buy` | 100 × the bet | a spin that always triggers the free spins |

Wins are multiples of the **bet**, so `payout_multiplier = total_win_x ÷ cost` and `payout_amount = amount × multiplier = bet × total_win_x`. A game may switch the ante or the buy off (some jurisdictions forbid buying the feature). Asking for one then answers `422 invalid_params`, and no stake is taken. Your limits apply to the `amount`, so a buy needs a `max_bet` of at least 100 × the bet.

```json
// POST /v1/games/sugar-orchard/bets
{ "player_external_id": "12*3456", "amount": "2.00", "currency": "EUR", "params": { "mode": "base" } }
// 201
{ "bet_id": 9130, "game": "sugar-orchard", "status": "won", "amount": "2.00000000", "currency": "EUR",
  "multiplier": "7.8500", "payout_amount": "15.70000000",
  "outcome": {
    "model": "sugar-orchard", "variant": "v1-9650", "mode": "base", "cost": "1.00",
    "spins": [{ "grid": "EEEIFESGGHGGEDBFIIHGGGIDHGHIEF", "mults": [],
                "tumbles": [{ "wins": [{ "symbol": "G", "count": 8, "win_x": "1.60" }], "fill": ["", "HF", "EI", "I", "EI", "H"], "fill_mults": [] }, "…"],
                "scatter_win_x": "0.00", "win_x": "7.85", "free_spins_awarded": 0 }],
    "base_win_x": "7.85", "free_spins": 0, "free_spins_win_x": "0.00", "total_win_x": "7.85",
    "max_win_reached": false, "win": true, "payout_multiplier": "7.8500", "rtp": "0.9650" },
  "fairness": { "server_seed_hash": "…", "client_seed": "…", "nonce": 1 },
  "wallet_tx_id": "88140" }
```

**Reading `outcome`:**
- **`spins`:** The paid spin comes first, then each free spin.
- **`grid`:** One letter per cell, column by column, top to bottom. `S` is the scatter and `M` a multiplier star; the stars' values are in `mults`, in cell order.
- **`tumbles`:** Each tumble lists what paid. `fill` holds each column's new symbols, top to bottom, and `fill_mults` the new stars' values.
- **Free spins:** A free spin also carries `multiplier`, the stars' sum it was multiplied by (0 when it didn't pay), and `retrigger`.
- **`max_win_reached`:** The total stops at the game's max win (5,000× the bet for Sugar Orchard), and the feature ends there.
- **`win_x` amounts:** All `…_win_x` values are multiples of the bet.

**Fairness.** Slots use the same seed pair and nonces as dice.
- `GET /v1/fairness/{code}` publishes the draw order, the paytable and every weight table.
- `GET /v1/fairness/{code}/verify?server_seed=…&client_seed=…&nonce=…&mode=…&variant=…` replays a bet and returns its full `outcome`. Take `variant` from the bet's outcome: a game's RTP variant can change later, but a bet always verifies with the one it was played with.

**Embedding the page yourself (relay play).**
1. Embed `/games/slot?game={code}`.
2. The page posts `place_bet` with `{ amount, params: { mode } }`.
3. Call `POST /v1/games/{code}/bets` and answer `bet_placed_result` exactly as for dice.

The page plays the whole outcome back before it shows the new balance. It never works a balance out itself: if your `bet_placed_result` has no `player_balance`, the balance shows as "—" and the page sends `refresh_balance`, which you answer with `balance_update`. Optionally add `balance_after_stake` (your balance right after the stake) to `bet_placed_result`; the page shows it while the outcome plays. Send the game's limits in `player_info` (`limits: { min_bet, max_bet, max_win }`): the page then offers only the bet steps inside them and disables a buy that would exceed `max_bet`.

### Max win

When a game has limits for the bet's currency, a payout never exceeds the effective `max_win`.
A crash bet that reaches its max win is cashed out automatically, with `is_auto: true`. The max
win is fixed when the bet is placed.

---

## Contact

Technical questions, secret rotation requests, or production allow-listing: `dev@arkingroup.com`.

Production credentials and the production `base_url` are issued through Orange's onboarding flow — do **not** commit them to source control. Use environment variables or your secret manager.

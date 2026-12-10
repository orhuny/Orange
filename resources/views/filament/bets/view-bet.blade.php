{{-- A bet in the admin panel (App\Filament\Resources\BetResource\Pages\ViewBet): the result at a
     glance, the replay (the game itself, in a frame), the fairness check, the money, and the round
     in words. Styles: public/css/majestic-admin.css, "Bet page" (.mg-bet…). --}}
@php
    use App\Domain\Game\Enums\BetStatus;

    $currency = $bet->currency;
    $won = $status === BetStatus::Won;
    $lost = $status === BetStatus::Lost;
    $resultLabel = match (true) {
        $won => 'Won',
        $lost => 'Lost',
        default => ucfirst(str_replace('_', ' ', (string) $status?->value)),
    };
    $typeLabel = match ($game?->type) { 'slot' => 'Slot', 'crash' => 'Crash', 'dice' => 'Dice', default => ucfirst((string) $game?->type) };
    $stepIcon = [
        'win' => 'heroicon-m-sparkles', 'mult' => 'heroicon-m-x-mark', 'tide' => 'heroicon-m-arrow-trending-up', 'scatter' => 'heroicon-m-star',
        'feature' => 'heroicon-m-gift', 'none' => 'heroicon-m-minus', 'total' => 'heroicon-m-calculator', 'paid' => 'heroicon-m-banknotes',
        'crash' => 'heroicon-m-bolt', 'loss' => 'heroicon-m-bolt-slash', 'event' => 'heroicon-m-clock', 'bet' => 'heroicon-m-ticket', 'start' => 'heroicon-m-play',
    ];
    $fairIcon = match ($verify['state']) { 'verified' => 'heroicon-s-shield-check', 'mismatch' => 'heroicon-s-shield-exclamation', default => 'heroicon-o-shield-check' };
    $seeds = $verify['seeds'];
    $freeSpins = collect($roundRecord)->filter(fn ($s) => str_starts_with($s['title'], 'Free spin'))->values();
    $mainSections = collect($roundRecord)->reject(fn ($s) => str_starts_with($s['title'], 'Free spin'))->values();
@endphp

<x-filament-panels::page>
    <div class="mg-bet">
        {{-- ---- The result at a glance ---- --}}
        <section @class(['mg-bet-hero', 'is-won' => $won, 'is-lost' => $lost]) @if ($thumbnail) style="--mg-art: url('{{ $thumbnail }}')" @endif>
            <div class="mg-bet-hero-art" aria-hidden="true"></div>
            <div class="mg-bet-hero-main">
                @if ($thumbnail)
                    <img class="mg-bet-thumb" src="{{ $thumbnail }}" alt="">
                @else
                    <div class="mg-bet-thumb mg-bet-thumb-blank" aria-hidden="true">
                        <x-filament::icon :icon="match ($game?->type) { 'crash' => 'heroicon-o-rocket-launch', 'dice' => 'heroicon-o-cube', 'slot' => 'heroicon-o-sparkles', default => 'heroicon-o-puzzle-piece' }" />
                    </div>
                @endif
                <div class="mg-bet-hero-text">
                    <div class="mg-bet-eyebrow">
                        <span class="mg-chip">{{ $typeLabel }}</span>
                        @if ($mode)<span class="mg-chip mg-chip-soft">{{ $mode }}</span>@endif
                        @if ($bet->round)<span class="mg-chip mg-chip-soft mg-mono">Round {{ substr($bet->round->round_uuid, 0, 8) }}</span>@endif
                    </div>
                    <div class="mg-bet-game">{{ $game?->name ?? 'Unknown game' }}</div>
                    <div class="mg-bet-who">
                        <span><x-filament::icon icon="heroicon-m-user" /> {{ $bet->player?->external_player_id ?? '—' }}</span>
                        <span><x-filament::icon icon="heroicon-m-building-storefront" /> {{ $bet->operator?->slug ?? '—' }}</span>
                        <span><x-filament::icon icon="heroicon-m-clock" /> {{ $bet->placed_at?->utc()->format('j M Y, H:i:s') }} UTC</span>
                    </div>
                </div>
                <div @class(['mg-bet-result', 'is-won' => $won, 'is-lost' => $lost])>
                    <x-filament::icon :icon="$won ? 'heroicon-s-trophy' : ($lost ? 'heroicon-s-x-circle' : 'heroicon-s-clock')" />
                    <span>{{ $resultLabel }}</span>
                </div>
            </div>
            <dl class="mg-bet-stats">
                <div><dt>Stake</dt><dd>{{ number_format((float) $stats['stake'], 2) }} <small>{{ $currency }}</small></dd></div>
                <div class="is-win"><dt>Win</dt><dd>{{ number_format((float) $stats['win'], 2) }} <small>{{ $currency }}</small></dd></div>
                <div><dt>Multiplier</dt><dd>{{ $stats['multiplier'] }}</dd></div>
                <div @class(['is-pos' => $stats['net'] !== null && (float) $stats['net'] > 0, 'is-neg' => $stats['net'] !== null && (float) $stats['net'] < 0])>
                    <dt>Net for the player</dt>
                    <dd>{{ $stats['net'] === null ? '—' : ((float) $stats['net'] > 0 ? '+' : '').number_format((float) $stats['net'], 2) }} @if ($stats['net'] !== null)<small>{{ $currency }}</small>@endif</dd>
                </div>
            </dl>
        </section>

        <div class="mg-bet-grid">
            {{-- ---- The replay: the game itself, playing the stored result ---- --}}
            <section class="mg-card mg-replay"
                     x-data="{ open: @js($autoplay && $replayable), done: false, lang: @js($replayLanguage), url: @js($replayUrl) }"
                     x-on:message.window="if ($event.origin === location.origin && $event.data?.type === 'replay_done') done = true">
                <header class="mg-card-head">
                    <div>
                        <h3><x-filament::icon icon="heroicon-m-play-circle" /> Replay</h3>
                        <p>The bet played back in the game itself, from the record stored with it. Nothing is bet or paid.</p>
                    </div>
                    @if ($replayable)
                        <div class="mg-replay-tools">
                            {{-- The game's words in the player's language (the one they played in, to start), or any other. --}}
                            @if (count($languages) > 1)
                                <div class="mg-seg" role="group" aria-label="Replay language">
                                    @foreach ($languages as $code => $name)
                                        <button type="button" title="{{ $name }}{{ $code === $replayLanguage ? ' (the player\'s language)' : '' }}"
                                                x-bind:class="{ 'is-on': lang === @js($code) }" x-bind:aria-pressed="lang === @js($code)"
                                                x-on:click="if (lang !== @js($code)) { lang = @js($code); done = false; }">{{ strtoupper($code) }}</button>
                                    @endforeach
                                </div>
                            @endif
                            <button type="button" class="mg-btn mg-btn-primary" x-show="open" x-cloak
                                    x-on:click="done = false; $refs.frame?.contentWindow?.postMessage({ type: 'replay_play' }, location.origin)">
                                <x-filament::icon icon="heroicon-m-arrow-path" /> <span x-text="done ? 'Replay again' : 'Play'">Play</span>
                            </button>
                            <button type="button" class="mg-btn" x-show="open" x-cloak x-on:click="$refs.frame?.requestFullscreen?.()">
                                <x-filament::icon icon="heroicon-m-arrows-pointing-out" /> Full screen
                            </button>
                        </div>
                    @endif
                </header>

                <div @class(['mg-stage', 'is-dice' => $game?->type === 'dice'])>
                    @if ($replayable)
                        <template x-if="open">
                            <iframe x-ref="frame" x-bind:src="url + '&lang=' + lang" title="Replay of bet #{{ $bet->getKey() }}"
                                    allow="autoplay; fullscreen" allowfullscreen></iframe>
                        </template>
                        <button type="button" class="mg-stage-poster" x-show="!open" x-on:click="open = true"
                                @if ($thumbnail) style="--mg-art: url('{{ $thumbnail }}')" @endif>
                            <span class="mg-stage-play" aria-hidden="true"><x-filament::icon icon="heroicon-s-play" /></span>
                            <span class="mg-stage-label">Play bet #{{ $bet->getKey() }}</span>
                            <span class="mg-stage-sub">{{ $game?->name }} · {{ number_format((float) $stats['stake'], 2) }} {{ $currency }}{{ $mode ? ' · '.$mode : '' }}</span>
                        </button>
                    @else
                        <div class="mg-stage-empty">
                            <x-filament::icon icon="heroicon-o-clock" />
                            <strong>Nothing to replay yet</strong>
                            <span>A bet can be played back once its result exists (a crash bet: once its round has crashed).</span>
                        </div>
                    @endif
                </div>
            </section>

            <div class="mg-bet-side">
                {{-- ---- Fairness ---- --}}
                <section class="mg-card mg-fair is-{{ $verify['state'] }}">
                    <div class="mg-fair-head">
                        <span class="mg-fair-badge"><x-filament::icon :icon="$fairIcon" /></span>
                        <div>
                            <h3>{{ $verify['title'] }}</h3>
                            <p>{{ $verify['detail'] }}</p>
                        </div>
                    </div>
                    @if ($verify['checks'])
                        <ul class="mg-checks">
                            @foreach ($verify['checks'] as $check)
                                <li @class(['is-ok' => $check['ok'], 'is-bad' => ! $check['ok']])>
                                    <x-filament::icon :icon="$check['ok'] ? 'heroicon-m-check-circle' : 'heroicon-m-exclamation-triangle'" />
                                    <div><b>{{ $check['label'] }}</b><span>{{ $check['detail'] }}</span></div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    <dl class="mg-seeds">
                        <div><dt>{{ ($seeds['kind'] ?? '') === 'round' ? 'Round server seed hash' : 'Server seed hash' }}</dt><dd class="mg-mono" title="{{ $seeds['server_seed_hash'] ?? '' }}">{{ $seeds['server_seed_hash'] ?? '—' }}</dd></div>
                        <div><dt>Server seed</dt><dd class="mg-mono">{{ $seeds['server_seed'] ?? 'Not revealed yet: checked on the server, never shown' }}</dd></div>
                        <div class="mg-seeds-pair"><div><dt>Client seed</dt><dd class="mg-mono">{{ $seeds['client_seed'] ?? '—' }}</dd></div><div><dt>Nonce</dt><dd class="mg-mono">{{ $seeds['nonce'] ?? '—' }}</dd></div></div>
                    </dl>
                </section>

                {{-- ---- Money ---- --}}
                <section class="mg-card mg-money">
                    <header class="mg-card-head"><div><h3><x-filament::icon icon="heroicon-m-banknotes" /> Money</h3><p>As the casino's wallet answered each call.</p></div></header>
                    @if ($payload && ($payload['balance_before'] || $payload['balance_after']))
                        <div class="mg-balances">
                            <div><small>Before</small><b>{{ $payload['balance_before'] ? number_format((float) $payload['balance_before'], 2) : '—' }}</b></div>
                            <x-filament::icon icon="heroicon-m-arrow-long-right" />
                            <div><small>After the stake</small><b>{{ $payload['balance_after_stake'] ? number_format((float) $payload['balance_after_stake'], 2) : '—' }}</b></div>
                            <x-filament::icon icon="heroicon-m-arrow-long-right" />
                            <div><small>After</small><b>{{ $payload['balance_after'] ? number_format((float) $payload['balance_after'], 2) : '—' }}</b></div>
                        </div>
                    @endif
                    @forelse ($wallet as $tx)
                        <div class="mg-tx">
                            <span class="mg-tx-type is-{{ $tx['type'] }}">{{ ucfirst((string) $tx['type']) }}</span>
                            <span class="mg-tx-amount">{{ $tx['type'] === 'debit' ? '−' : '+' }}{{ number_format((float) $tx['amount'], 2) }} <small>{{ $tx['currency'] }}</small></span>
                            <span class="mg-tx-status is-{{ $tx['status'] }}">{{ $tx['status'] }}</span>
                            <span class="mg-tx-time">{{ $tx['at'] ? \Illuminate\Support\Carbon::parse($tx['at'])->utc()->format('H:i:s') : '' }}</span>
                        </div>
                    @empty
                        <p class="mg-muted">No wallet calls recorded for this bet.</p>
                    @endforelse
                </section>
            </div>
        </div>

        {{-- ---- The round, in words ---- --}}
        <section class="mg-card mg-record">
            <header class="mg-card-head">
                <div><h3><x-filament::icon icon="heroicon-m-document-text" /> Round record</h3><p>What happened, step by step: the stored record the replay plays.</p></div>
            </header>

            @if (! $roundRecord)
                <p class="mg-muted">No result is stored for this bet yet.</p>
            @endif

            @foreach ($mainSections as $section)
                @if ($section['title'] === 'Result' && $freeSpins->isNotEmpty())
                    <div class="mg-free">
                        <div class="mg-free-head"><x-filament::icon icon="heroicon-m-gift" /> {{ $freeSpins->count() }} free spins</div>
                        <div class="mg-free-grid">
                            @foreach ($freeSpins as $spin)
                                @include('filament.bets.record-section', ['section' => $spin, 'stepIcon' => $stepIcon])
                            @endforeach
                        </div>
                    </div>
                @endif
                @include('filament.bets.record-section', ['section' => $section, 'stepIcon' => $stepIcon])
            @endforeach

            <details class="mg-raw">
                <summary><x-filament::icon icon="heroicon-m-code-bracket" /> Stored record (JSON)</summary>
                <pre>{{ $raw }}</pre>
            </details>
        </section>
    </div>
</x-filament-panels::page>

{{-- Wallet reconciliation (App\Filament\Pages\Reports\WalletReconciliationPage): per operator and
     currency, the bets against what the wallet confirmed and the ledger itself; then what still
     needs the wallet or a person. Styles: public/css/majestic-admin.css, "Reports" (.mg-report…). --}}
@php
    use App\Domain\Reporting\Money;

    $flag = fn (string $amount): string => Money::isZero($amount) ? '' : 'is-warn';
    $tone = fn (string $amount): string => match (bccomp($amount, '0', 8)) { 1 => 'is-pos', -1 => 'is-neg', default => '' };
@endphp

<x-filament-panels::page>
    {{ $this->filtersForm }}

    <div class="mg-report" wire:loading.class="is-loading">
        {{-- What needs attention, at a glance. --}}
        <section class="mg-report-flags">
            <article @class(['mg-card', 'mg-flag', 'is-ok' => $unconfirmedCount === 0, 'is-warn' => $unconfirmedCount > 0])>
                <x-filament::icon :icon="$unconfirmedCount === 0 ? 'heroicon-o-check-circle' : 'heroicon-o-clock'" />
                <div>
                    <strong>{{ number_format($unconfirmedCount) }}</strong>
                    <span>{{ $unconfirmedCount === 1 ? 'win or refund' : 'wins or refunds' }} the wallet hasn't confirmed yet</span>
                </div>
            </article>
            <article @class(['mg-card', 'mg-flag', 'is-ok' => $gaveUp === 0, 'is-bad' => $gaveUp > 0])>
                <x-filament::icon :icon="$gaveUp === 0 ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'" />
                <div>
                    <strong>{{ number_format($gaveUp) }}</strong>
                    <span>{{ $gaveUp === 1 ? 'call' : 'calls' }} whose {{ $maxAttempts }} automatic retries ran out: a person must settle {{ $gaveUp === 1 ? 'it' : 'them' }} with the operator</span>
                </div>
            </article>
            <article @class(['mg-card', 'mg-flag', 'is-ok' => $missingCount === 0, 'is-bad' => $missingCount > 0])>
                <x-filament::icon :icon="$missingCount === 0 ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle'" />
                <div>
                    <strong>{{ number_format($missingCount) }}</strong>
                    <span>{{ $missingCount === 1 ? 'win' : 'wins' }} never sent to the wallet{{ $missingCount === 0 ? ', as it should be' : '' }}</span>
                </div>
            </article>
        </section>

        <section class="mg-card mg-report-card">
            <header class="mg-card-head">
                <div>
                    <h3><x-filament::icon icon="heroicon-m-scale" /> By operator · {{ $period->label() }}</h3>
                    <p>
                        <b>Bets</b>: the stake of bets placed and the wins of bets settled in the period, and how much of each the wallet has not confirmed for those very bets.
                        <b>Ledger</b>: the wallet calls made in the period that it confirmed; net is what the operator's wallet kept.
                    </p>
                </div>
            </header>

            @if ($rows === [])
                <div class="mg-report-none">No bets and no wallet calls in this period.</div>
            @else
                <div class="mg-report-scroll">
                    <table class="mg-report-table">
                        <thead>
                            <tr class="mg-report-bands">
                                <th colspan="2"></th>
                                <th colspan="4">Bets</th>
                                <th colspan="4">Ledger</th>
                                <th colspan="3">Needs attention</th>
                            </tr>
                            <tr>
                                <th>Operator</th>
                                <th>Currency</th>
                                <th class="is-num">Stake</th>
                                <th class="is-num">Not confirmed</th>
                                <th class="is-num">Wins</th>
                                <th class="is-num">Not confirmed</th>
                                <th class="is-num">Debited</th>
                                <th class="is-num">Credited</th>
                                <th class="is-num">Refunded</th>
                                <th class="is-num">Net</th>
                                <th class="is-num">Awaiting wallet</th>
                                <th class="is-num">Retries out</th>
                                <th class="is-num">Stakes refused</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="rec-{{ $row['operator_id'] }}-{{ $row['currency'] }}">
                                    <td class="mg-report-key"><span>{{ $row['operator'] }}</span>@if ($row['slug'])<small>{{ $row['slug'] }}</small>@endif</td>
                                    <td><span class="mg-chip mg-chip-soft">{{ $row['currency'] }}</span></td>
                                    <td class="is-num">{{ Money::display($row['bet_stake']) }}</td>
                                    <td class="is-num {{ $flag($row['stake_unconfirmed']) }}">{{ Money::display($row['stake_unconfirmed']) }}</td>
                                    <td class="is-num">{{ Money::display($row['bet_wins']) }}</td>
                                    <td class="is-num {{ $flag($row['wins_unconfirmed']) }}">{{ Money::display($row['wins_unconfirmed']) }}</td>
                                    <td class="is-num">{{ Money::display($row['debited']) }}</td>
                                    <td class="is-num">{{ Money::display($row['credited']) }}</td>
                                    <td class="is-num">{{ Money::display($row['refunded']) }}</td>
                                    <td class="is-num {{ $tone($row['net']) }}">{{ Money::display($row['net']) }}</td>
                                    <td @class(['is-num', 'is-warn' => $row['unconfirmed'] > 0])>
                                        @if ($row['unconfirmed'] > 0){{ Money::display($row['unconfirmed_amount']) }} <small>({{ number_format($row['unconfirmed']) }})</small>@else — @endif
                                    </td>
                                    <td @class(['is-num', 'is-bad' => $row['gave_up'] > 0])>{{ $row['gave_up'] ?: '—' }}</td>
                                    <td class="is-num mg-muted-cell">{{ $row['failed_debits'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($unconfirmed !== [])
            <section class="mg-card mg-report-card">
                <header class="mg-card-head">
                    <div>
                        <h3><x-filament::icon icon="heroicon-m-clock" /> Awaiting the wallet</h3>
                        <p>
                            Wins and refunds sent up to the end of the period that the wallet hasn't confirmed: players are still owed them. They are retried automatically
                            (up to {{ $maxAttempts }} times); those whose retries ran out come first.
                            @if ($unconfirmedCount > count($unconfirmed)) The first {{ count($unconfirmed) }} of {{ number_format($unconfirmedCount) }}.@endif
                            @if ($ledgerUrl) <a class="mg-link" href="{{ $ledgerUrl }}">Open the wallet ledger</a>@endif
                        </p>
                    </div>
                </header>
                <div class="mg-report-scroll">
                    <table class="mg-report-table">
                        <thead>
                            <tr>
                                <th>Call</th>
                                <th>Bet</th>
                                @if ($showOperator)<th>Operator</th>@endif
                                <th>Player</th>
                                <th>Type</th>
                                <th class="is-num">Amount</th>
                                <th>Status</th>
                                <th class="is-num">Retries</th>
                                <th>Sent (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($unconfirmed as $tx)
                                @php $url = $tx->bet_id ? $betUrl($tx->bet_id) : null; @endphp
                                <tr wire:key="tx-{{ $tx->id }}">
                                    <td class="mg-mono">#{{ $tx->id }}</td>
                                    <td>@if ($url)<a class="mg-link" href="{{ $url }}">#{{ $tx->bet_id }}</a>@else{{ $tx->bet_id ? '#'.$tx->bet_id : '—' }}@endif</td>
                                    @if ($showOperator)<td>{{ $tx->operator ?? '—' }}</td>@endif
                                    <td>{{ $tx->player ?? '—' }}</td>
                                    <td>{{ $tx->type === 'rollback' ? 'Refund' : 'Win' }}</td>
                                    <td class="is-num">{{ Money::display(Money::of($tx->amount)) }} <small>{{ $tx->currency }}</small></td>
                                    <td>{{ ucfirst($tx->status) }}</td>
                                    <td @class(['is-num', 'is-bad' => (int) $tx->attempts >= $maxAttempts])>{{ (int) $tx->attempts }}{{ (int) $tx->attempts >= $maxAttempts ? ' · given up' : '' }}</td>
                                    <td class="mg-muted-cell">{{ \Illuminate\Support\Carbon::parse($tx->created_at)->utc()->format('j M Y, H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($missing !== [])
            <section class="mg-card mg-report-card">
                <header class="mg-card-head">
                    <div>
                        <h3><x-filament::icon icon="heroicon-m-x-circle" /> Wins with no credit</h3>
                        <p>Won bets settled in the period whose win was never sent to the wallet. A win is written together with its credit, so each of these is a fault to look into.
                            @if ($missingCount > count($missing)) The first {{ count($missing) }} of {{ number_format($missingCount) }}.@endif</p>
                    </div>
                </header>
                <div class="mg-report-scroll">
                    <table class="mg-report-table">
                        <thead>
                            <tr>
                                <th>Bet</th>
                                @if ($showOperator)<th>Operator</th>@endif
                                <th>Player</th>
                                <th class="is-num">Stake</th>
                                <th class="is-num">Win</th>
                                <th>Settled (UTC)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($missing as $bet)
                                @php $url = $betUrl($bet->id); @endphp
                                <tr wire:key="miss-{{ $bet->id }}">
                                    <td>@if ($url)<a class="mg-link" href="{{ $url }}">#{{ $bet->id }}</a>@else #{{ $bet->id }} @endif</td>
                                    @if ($showOperator)<td>{{ $bet->operator ?? '—' }}</td>@endif
                                    <td>{{ $bet->player ?? '—' }}</td>
                                    <td class="is-num">{{ Money::display(Money::of($bet->amount)) }} <small>{{ $bet->currency }}</small></td>
                                    <td class="is-num">{{ Money::display(Money::of($bet->payout_amount)) }} <small>{{ $bet->currency }}</small></td>
                                    <td class="mg-muted-cell">{{ \Illuminate\Support\Carbon::parse($bet->settled_at)->utc()->format('j M Y, H:i:s') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>

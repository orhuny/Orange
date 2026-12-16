{{-- The financial report (App\Filament\Pages\Reports\FinancialReportPage): the period's totals per
     currency, then one row per group and currency. Styles: public/css/majestic-admin.css, "Reports"
     (.mg-report…). --}}
@php
    use App\Domain\Reporting\FinancialReport;
    use App\Domain\Reporting\Money;

    $group = $report->group;
    $isGame = $group === 'game';
    $isPlayer = $group === 'player';
    $keyLabel = FinancialReport::GROUPS[$group];
    $columns = array_filter([
        'bets' => 'Bets',
        'players' => $isPlayer ? null : 'Players',
        'stake' => 'Stake',
        'wins' => 'Wins',
        'ggr' => 'GGR',
        'rtp' => 'RTP',
    ]);
    $tone = fn (string $amount): string => match (bccomp($amount, '0', 8)) { 1 => 'is-pos', -1 => 'is-neg', default => '' };
@endphp

<x-filament-panels::page>
    {{ $this->filtersForm }}

    <div class="mg-report" wire:loading.class="is-loading">
        <section class="mg-report-totals">
            @forelse ($totals as $total)
                <article class="mg-card mg-total">
                    <header>
                        <span class="mg-chip">{{ $total['currency'] }}</span>
                        <span class="mg-total-period">{{ $report->period->label() }} · UTC</span>
                    </header>
                    <dl>
                        <div><dt>Stake</dt><dd>{{ Money::display($total['stake']) }}</dd></div>
                        <div><dt>Wins</dt><dd>{{ Money::display($total['wins']) }}</dd></div>
                        <div class="{{ $tone($total['ggr']) }}"><dt>GGR</dt><dd>{{ Money::display($total['ggr']) }}</dd></div>
                        <div><dt>RTP</dt><dd>{{ $total['rtp'] === null ? '—' : $total['rtp'].'%' }}</dd></div>
                        <div><dt>Bets</dt><dd>{{ number_format($total['bets']) }}</dd></div>
                        <div><dt>Players</dt><dd>{{ number_format($total['players']) }}</dd></div>
                    </dl>
                </article>
            @empty
                <article class="mg-card mg-report-empty">
                    <x-filament::icon icon="heroicon-o-chart-bar" />
                    <div>
                        <h3>No settled bets</h3>
                        <p>Nothing was won or lost in {{ $report->period->label() }} with these filters.</p>
                    </div>
                </article>
            @endforelse
        </section>

        @if ($rows !== [])
            <section class="mg-card mg-report-card">
                <header class="mg-card-head">
                    <div>
                        <h3><x-filament::icon icon="heroicon-m-table-cells" /> By {{ strtolower($keyLabel) }}</h3>
                        <p>
                            @if ($isPlayer && $count > count($rows))
                                The first {{ number_format(count($rows)) }} of {{ number_format($count) }} rows, in the order shown. The download has every one.
                            @elseif ($isGame)
                                RTP against each game's target. Over few bets RTP swings widely, slots most of all: judge it over many.
                            @elseif ($isPlayer)
                                Sort by GGR, lowest first, to see the biggest winners; click a player to open them.
                            @else
                                {{ number_format(count($rows)) }} {{ \Illuminate\Support\Str::plural('row', count($rows)) }}. Click a column to sort by it.
                            @endif
                        </p>
                    </div>
                </header>

                <div class="mg-report-scroll">
                    <table class="mg-report-table">
                        <thead>
                            <tr>
                                <th>
                                    <button type="button" wire:click="sortBy('key')" @class(['mg-sort', 'is-on' => $report->sort === 'key'])>
                                        {{ $keyLabel }}
                                        @if ($report->sort === 'key')<x-filament::icon :icon="$report->direction === 'asc' ? 'heroicon-m-chevron-up' : 'heroicon-m-chevron-down'" />@endif
                                    </button>
                                </th>
                                <th>Currency</th>
                                @foreach ($columns as $column => $label)
                                    <th class="is-num">
                                        <button type="button" wire:click="sortBy('{{ $column }}')" @class(['mg-sort', 'is-on' => $report->sort === $column])>
                                            @if ($report->sort === $column)<x-filament::icon :icon="$report->direction === 'asc' ? 'heroicon-m-chevron-up' : 'heroicon-m-chevron-down'" />@endif
                                            {{ $label }}
                                        </button>
                                    </th>
                                @endforeach
                                @if ($isGame)
                                    <th class="is-num">Target</th>
                                    <th class="is-num">RTP − target</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr wire:key="row-{{ $row['key'] }}-{{ $row['currency'] }}">
                                    <td class="mg-report-key">
                                        @php $url = $isPlayer ? $playerUrl($row['key']) : null; @endphp
                                        @if ($url)
                                            <a href="{{ $url }}" class="mg-link">{{ $row['label'] }}</a>
                                        @else
                                            <span>{{ $row['label'] }}</span>
                                        @endif
                                        @if ($row['detail'] && (! $isPlayer || $showOperator))
                                            <small>{{ $row['detail'] }}</small>
                                        @endif
                                    </td>
                                    <td><span class="mg-chip mg-chip-soft">{{ $row['currency'] }}</span></td>
                                    <td class="is-num">{{ number_format($row['bets']) }}</td>
                                    @unless ($isPlayer)<td class="is-num">{{ number_format($row['players']) }}</td>@endunless
                                    <td class="is-num">{{ Money::display($row['stake']) }}</td>
                                    <td class="is-num">{{ Money::display($row['wins']) }}</td>
                                    <td class="is-num {{ $tone($row['ggr']) }}">{{ Money::display($row['ggr']) }}</td>
                                    <td class="is-num">{{ $row['rtp'] === null ? '—' : $row['rtp'].'%' }}</td>
                                    @if ($isGame)
                                        <td class="is-num mg-muted-cell">{{ $row['target'] === null ? '—' : $row['target'].'%' }}</td>
                                        <td class="is-num mg-muted-cell">{{ $row['delta'] === null ? '—' : (bccomp($row['delta'], '0', 2) > 0 ? '+' : '').$row['delta'] }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            @foreach ($totals as $total)
                                <tr>
                                    <td>Total</td>
                                    <td><span class="mg-chip mg-chip-soft">{{ $total['currency'] }}</span></td>
                                    <td class="is-num">{{ number_format($total['bets']) }}</td>
                                    @unless ($isPlayer)<td class="is-num">{{ number_format($total['players']) }}</td>@endunless
                                    <td class="is-num">{{ Money::display($total['stake']) }}</td>
                                    <td class="is-num">{{ Money::display($total['wins']) }}</td>
                                    <td class="is-num {{ $tone($total['ggr']) }}">{{ Money::display($total['ggr']) }}</td>
                                    <td class="is-num">{{ $total['rtp'] === null ? '—' : $total['rtp'].'%' }}</td>
                                    @if ($isGame)<td></td><td></td>@endif
                                </tr>
                            @endforeach
                        </tfoot>
                    </table>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>

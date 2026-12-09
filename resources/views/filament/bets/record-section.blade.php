{{-- One part of a bet's round record (view-bet.blade.php): a spin, a free spin, the round or the result. --}}
<article @class(['mg-step-group', 'is-result' => $section['title'] === 'Result', 'is-free' => str_starts_with($section['title'], 'Free spin')])>
    <header>
        <b>{{ $section['title'] }}</b>
        @if ($section['meta'])<span class="mg-step-meta">{{ $section['meta'] }}</span>@endif
        @if ($section['win'] !== null)
            <span @class(['mg-step-win', 'is-zero' => (float) $section['win'] == 0])>{{ $section['win'] }}</span>
        @endif
    </header>
    <ol class="mg-steps">
        @foreach ($section['steps'] as $step)
            <li class="is-{{ $step['kind'] }}">
                <span class="mg-step-icon">
                    @if (! empty($step['symbol']['img']))
                        <img src="{{ $step['symbol']['img'] }}" alt="" loading="lazy">
                    @else
                        <x-filament::icon :icon="$stepIcon[$step['kind']] ?? 'heroicon-m-chevron-right'" />
                    @endif
                </span>
                <span class="mg-step-text">
                    @if (! empty($step['label']))<span class="mg-step-label">{{ $step['label'] }}</span>@endif
                    @if (! empty($step['time']))<span class="mg-step-label mg-mono">{{ $step['time'] }}</span>@endif
                    {{ $step['text'] }}
                </span>
                @if (! empty($step['amount']))<span class="mg-step-amount">{{ $step['amount'] }}</span>@endif
            </li>
        @endforeach
    </ol>
</article>

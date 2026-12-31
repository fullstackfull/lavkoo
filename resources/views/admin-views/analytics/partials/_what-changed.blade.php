{{-- What moved since the period before, the furthest first: to one side what grew, to the other what shrank. More visits that leave at the first page are no growth, so that one is told the other way round. --}}
@php
    $told = collect([
        ['name' => translate('orders'), 'of' => 'orders'],
        ['name' => translate('visitors'), 'of' => 'visitors'],
        ['name' => translate('pageviews'), 'of' => 'pageviews'],
        ['name' => translate('cart_additions'), 'of' => 'cart_adds'],
        ['name' => translate('conversion_rate'), 'of' => 'conversion_rate', 'as' => '%'],
        ['name' => translate('bounce_rate'), 'of' => 'bounce_rate', 'as' => '%', 'isWorseWhenMore' => true],
        ['name' => translate('pages_per_visit'), 'of' => 'pages_per_session', 'as' => 'decimal'],
        ['name' => translate('time_on_the_shop'), 'of' => 'session_duration', 'as' => 'duration'],
    ])->filter(static fn (array $line): bool => $totals[$line['of']]['value'] !== null || $line['of'] !== 'visitors')->map(static function (array $line) use ($totals): array {
        [$now, $was] = [(float) $totals[$line['of']]['value'], (float) $totals[$line['of']]['previous']];
        $written = match ($line['as'] ?? '') {
            '%' => percentInFigures(figure: $now),
            'decimal' => round($now, 1),
            'duration' => gmdate($now >= 3600 ? 'H:i:s' : 'i:s', (int) $now),
            default => number_format($now),
        };

        return $line + ['now' => $written, 'moved' => $was > 0 ? round(100 * ($now - $was) / $was, 1) : null];
    })->sortByDesc(static fn (array $line): float => abs($line['moved'] ?? 0))->values();
    $far = max(10, min(150, (float) $told->max(static fn (array $line): float => abs($line['moved'] ?? 0))));
    $isCompared = $told->contains(static fn (array $line): bool => $line['moved'] !== null);
@endphp
<section @class(['k-pane k-changes', 'is-alone' => !$isCompared])>
    <header class="k-pane__head">
        <h2 class="k-title">{{ $isCompared ? translate('what_changed_most') : translate('the_period_at_a_glance') }}</h2>
        @if (!$isCompared)<span class="k-note">{{ translate('no_baseline') }}</span>@endif
    </header>
    <ol>
        @foreach ($told as $line)
            @php($moved = $line['moved'])
            <li @class(['is-less' => $moved < 0, 'is-bad' => $moved !== null && $moved != 0 && ($moved < 0) !== isset($line['isWorseWhenMore'])]) style="--k-far: {{ $moved === null ? 0 : round(min($far, abs($moved)) / $far * 100, 1) }}%; --k-turn: {{ $loop->index }}">
                <span class="k-changes__name">{{ $line['name'] }}</span>
                <b class="k-num">{{ $line['now'] }}</b>
                @if ($isCompared)
                <span class="k-changes__way" aria-hidden="true"><i></i></span>
                <span class="k-changes__by">@if ($moved === null)<span aria-label="{{ translate('no_baseline') }}">—</span>@else<bdi class="k-num">{{ percentInFigures(figure: ($moved > 0 ? '+' : '') . $moved) }}</bdi>@endif</span>
                @endif
            </li>
        @endforeach
    </ol>
</section>

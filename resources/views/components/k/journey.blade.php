@props([
    'title' => null,
    'total' => null,
    'steps',          // the way an order goes, in its order: [['label' =>, 'count' =>, 'href' =>, 'key' => null], …]
    'exits' => [],    // where an order leaves that way: the same shape, and 'after' for the place of the step it leaves behind
    'all' => null,    // the list of all of them, which stands before the first step: ['label' =>, 'count' =>, 'href' =>]
    'at' => null,     // on a list that is parted by its steps: the key of the step or the exit it shows, or 'all'
    'from' => null,   // 'door' for what comes back: the road then leads from the customer to the shop
])
{{-- A road with a stop for every step. charts.js draws the road through the stops; without it they are links with their figures. --}}
@php
    $exits = array_map(static fn (array $exit): array => $exit + ['after' => count($steps) - 1], $exits);
    $places = array_flip(array_map(static fn (array $step): string => $step['key'] ?? '', $steps)) + array_column($exits, 'after', 'key');
@endphp
<section {{ $attributes->merge(['class' => 'k-journey']) }}>
    @if ($title)
        <header class="k-pane__head k-journey__head">
            <h2 class="k-title">{{ $title }}</h2>
            @if ($total !== null)<span class="k-note k-num">{{ $total }}</span>@endif
        </header>
    @endif
    <div @class(['k-road', 'has-all' => $all, 'is-of-exits' => in_array($at, array_column($exits, 'key'), true)]) data-k-road @if ($at !== null && isset($places[$at])) data-k-road-at="{{ $places[$at] }}" @endif @if ($from) data-k-road-from="{{ $from }}" @endif style="--k-stops:{{ count($steps) }}">
        @if ($all)
            <a class="k-road__all" href="{{ $all['href'] }}" @if ($at === 'all') aria-current="page" @endif>
                <b class="k-num" data-k-stage="all">{{ number_format((int) $all['count']) }}</b>
                <span class="k-road__name">{{ $all['label'] }}</span>
            </a>
        @endif
        <ol class="k-road__stops">
            @foreach ($steps as $step)
                <li class="k-road__stop{{ (int) $step['count'] > 0 ? '' : ' is-empty' }}">
                    <a href="{{ $step['href'] }}" @if ($at !== null && $at === ($step['key'] ?? null)) aria-current="page" @endif>
                        <b class="k-num" @isset($step['key']) data-k-stage="{{ $step['key'] }}" @endisset>{{ number_format((int) $step['count']) }}</b>
                        <i class="k-road__mark" aria-hidden="true"></i>
                        <span class="k-road__name">{{ $step['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
        @if ($exits)
            <ul class="k-road__exits">
                @foreach ($exits as $exit)
                    <li class="k-road__exit" data-after="{{ $exit['after'] }}" style="--k-after:{{ $exit['after'] }}">
                        <i class="k-road__mark" aria-hidden="true"></i>
                        <a href="{{ $exit['href'] }}" @if ($at !== null && $at === ($exit['key'] ?? null)) aria-current="page" @endif>
                            <span>{{ $exit['label'] }}</span>
                            <b class="k-num" @isset($exit['key']) data-k-stage="{{ $exit['key'] }}" @endisset>{{ number_format((int) $exit['count']) }}</b>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>

@props([
    'title' => null,
    'total' => null,
    'steps',          // the way an order goes, in its order: [['label' =>, 'count' =>, 'href' =>, 'key' => null], …]
    'exits' => [],    // where an order leaves that way: the same shape, and 'after' for the place of the step it leaves behind
])
{{-- A road with a stop for every step. charts.js draws the road through the stops; without it they are links with their figures. --}}
<section {{ $attributes->merge(['class' => 'k-journey']) }}>
    @if ($title)
        <header class="k-pane__head k-journey__head">
            <h2 class="k-title">{{ $title }}</h2>
            @if ($total !== null)<span class="k-note k-num">{{ $total }}</span>@endif
        </header>
    @endif
    <div class="k-road" data-k-road style="--k-stops:{{ count($steps) }}">
        <ol class="k-road__stops">
            @foreach ($steps as $step)
                <li class="k-road__stop{{ (int) $step['count'] > 0 ? '' : ' is-empty' }}">
                    <a href="{{ $step['href'] }}">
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
                    <li class="k-road__exit" data-after="{{ $exit['after'] ?? count($steps) - 1 }}" style="--k-after:{{ $exit['after'] ?? count($steps) - 1 }}">
                        <i class="k-road__mark" aria-hidden="true"></i>
                        <a href="{{ $exit['href'] }}">
                            <span>{{ $exit['label'] }}</span>
                            <b class="k-num" @isset($exit['key']) data-k-stage="{{ $exit['key'] }}" @endisset>{{ number_format((int) $exit['count']) }}</b>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>

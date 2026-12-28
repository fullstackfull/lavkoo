{{-- The road of one order as the first thing of its page: where it is in a word, and the garden with a lamp and the time at each station. `tallOnly` keeps the road standing upright on every screen. --}}
@php
    $isAUpright = $tallOnly ?? false;
    $last = $road->stations[$road->reached - 1];
    $shapes = $isAUpright ? ['tall'] : ['wide', 'tall'];
    $places = [];
    foreach ($shapes as $shape) {
        $places[$shape] = new \App\Services\Theme\GardenRoad(shape: $shape, stations: count($road->stations), reached: $road->reached, left: $road->left !== null);
    }
    $words = array_map(static fn ($garden) => $garden->words(), $places);
    $ends = array_map(static fn ($garden) => $garden->wordsOfTheEnd(), $places);
@endphp
<div @class(['lk-way', 'is-upright' => $isAUpright])>
    @foreach ($shapes as $shape)<x-lk.garden :shape="$shape" :stations="count($road->stations)" :reached="$road->reached" :left="$road->left !== null" />@endforeach
    <ol class="lk-way__stations" aria-label="{{ translate('track_order') }}">
        @foreach ($road->stations as $number => $station)
            @continue($road->left !== null && $number >= $road->reached)
            <li @class(['is-behind' => $number + 1 < $road->reached || $road->hasArrived() || $road->left !== null, 'is-here' => $number + 1 === $road->reached && $road->left === null, 'is-at-the-' . $words['tall'][$number]['side']])
                style="--ty:{{ $words['tall'][$number]['down'] }}%@isset($words['wide']);--wx:{{ $words['wide'][$number]['at'] }}%;--wy:{{ $words['wide'][$number]['down'] }}%@endisset"
                @if ($number + 1 === $road->reached && $road->left === null) aria-current="step" @endif>
                <b>{{ $station['name'] }}</b>
                @if ($station['when'])<time datetime="{{ $station['when']->toIso8601String() }}">{{ dateForItsReaders(date: $station['when'], format: 'j M, g:i A') }}</time>@endif
            </li>
        @endforeach
        @if ($road->left)
            <li @class(['is-lost', 'stands-' . ($ends['wide']['side'] ?? 'after'), 'is-low' => $ends['tall']['down'] > 70, 'is-at-the-' . ($ends['tall']['at'] < 50 ? 'start' : 'end')])
                style="--ty:{{ $ends['tall']['down'] }}%@isset($ends['wide']);--wx:{{ $ends['wide']['at'] }}%;--wy:{{ $ends['wide']['down'] }}%@endisset" aria-current="step">
                <b>{{ $road->left['name'] }}</b>
                @if ($road->left['when'])<time datetime="{{ $road->left['when']->toIso8601String() }}">{{ dateForItsReaders(date: $road->left['when'], format: 'j M, g:i A') }}</time>@endif
            </li>
        @endif
    </ol>
</div>

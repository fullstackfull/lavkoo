{{-- The same sum over its days or months: one column for each, the best one in the light, and what was lost hanging in the colour of what falls. --}}
@php
    use App\Services\Reports\PlaceInWords;
@endphp
<section class="k-places">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('earning_Statistics') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
    @foreach ($earning_statistics_blocks as $block)
        @php
            $places = array_map(floatval(...), $block['statistics']['total_earning_statistics'] ?? []);
            $most = max([0.0, ...array_values($places)]);
            $least = min([0.0, ...array_values($places)]);
            $span = $most - $least;
            $best = $most > 0 ? array_search($most, $places, true) : null;
            $every = (int) ceil(count($places) / 12);
            $bestAt = $best === null ? 0 : (int) array_search($best, array_keys($places), true);
        @endphp
        <div class="k-beat-of" {{ $money->marks($block) }}>
            @if ($span > 0)
                <ol class="k-beat" style="--k-many: {{ count($places) }}; --k-ground: {{ round(-$least / $span * 100, 2) }}" @if ($every > 1) data-k-dense @endif aria-label="{{ translate('earning_Statistics') }}">
                    @foreach ($places as $place => $amount)
                        @php([$from, $tall] = [round((min(0, $amount) - $least) / $span * 100, 2), round(abs($amount) / $span * 100, 2)])
                        <li @class(['k-beat__time', 'is-best' => $place === $best, 'is-away' => $amount < 0]) style="--k-from: {{ $from }}; --k-tall: {{ $tall }}" @if ($loop->index % $every === 0) data-k-said @endif @if (($loop->index - $bestAt) % 2 === 0) data-k-few @endif
                            data-k-tip="{{ PlaceInWords::of(place: $place) }}" data-k-tip-note="{{ orderMoney(order: $block, amount: $amount) }}">
                            <span class="k-beat__field" aria-hidden="true"><i></i></span>
                            <span class="k-beat__place">{{ PlaceInWords::of(place: $place, month: 'M') }}</span>
                        </li>
                    @endforeach
                </ol>
                @if ($best !== null)
                    <p class="k-note">{{ translate('the_best_time') }}: <b>{{ PlaceInWords::of(place: $best) }}</b>, <b>{{ orderMoney(order: $block, amount: $places[$best]) }}</b></p>
                @endif
            @else
                <x-k.empty scene="lipstick_chart" :title="translate('nothing_was_earned_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
            @endif
        </div>
    @endforeach
</section>

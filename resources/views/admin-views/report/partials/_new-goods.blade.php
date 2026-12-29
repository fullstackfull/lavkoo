{{-- How many products came into the shop in each part of the period, and how they stand today. --}}
@php
    use App\Services\Reports\PlaceInWords;

    $places = array_map(intval(...), $chart_data['total_product'] ?? []);
    $most = max([0, ...array_values($places)]);
    $best = $most > 0 ? array_search($most, $places, true) : null;
    $every = (int) ceil(count($places) / 12);
    $bestAt = $best === null ? 0 : (int) array_search($best, array_keys($places), true);
@endphp
<section class="k-places">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('new_products') }}</h2><span class="k-note">{{ $period->inWords() }}</span></header>
    <div class="k-beat-of">
        @if ($most > 0)
            <ol class="k-beat" style="--k-many: {{ count($places) }}; --k-ground: 0" @if ($every > 1) data-k-dense @endif aria-label="{{ translate('new_products') }}">
                @foreach ($places as $place => $came)
                    <li @class(['k-beat__time', 'is-best' => $place === $best]) style="--k-from: 0; --k-tall: {{ round($came / $most * 100, 2) }}" @if ($loop->index % $every === 0) data-k-said @endif @if (($loop->index - $bestAt) % 2 === 0) data-k-few @endif
                        data-k-tip="{{ PlaceInWords::of(place: $place) }}" data-k-tip-note="{{ translate('products') }}: {{ number_format($came) }}">
                        <span class="k-beat__field" aria-hidden="true"><i></i></span>
                        <span class="k-beat__place">{{ PlaceInWords::of(place: $place, month: 'M', withItsYear: false) }}</span>
                    </li>
                @endforeach
            </ol>
        @else
            <x-k.empty scene="parcel_open" :title="translate('no_product_was_added_in_this_period')" :text="translate('choose_a_longer_period_to_see_more')" />
        @endif
    </div>
</section>

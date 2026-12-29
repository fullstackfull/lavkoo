{{-- Five things on a shelf that take the places the rule beside them gives them. They are an example and not the goods of the shop; the script moves the shelf into the open row. --}}
@php
    $things = [
        ['scene' => 'bottle_full', 'latest_created' => 3, 'priority' => 2, 'most_order' => 48, 'reviews_count' => 12, 'rating' => 4.1, 'letter' => translate('letter_b'), 'place' => 2, 'keyword' => 3],
        ['scene' => 'candle_out', 'latest_created' => 21, 'priority' => 5, 'most_order' => 96, 'reviews_count' => 31, 'rating' => 3.6, 'letter' => translate('letter_e'), 'place' => 5, 'keyword' => 1, 'waits' => 'out_of_stock_product'],
        ['scene' => 'gift', 'latest_created' => 1, 'priority' => 3, 'most_order' => 7, 'reviews_count' => 4, 'rating' => 4.9, 'letter' => translate('letter_a'), 'place' => 1, 'keyword' => 5],
        ['scene' => 'parcel', 'latest_created' => 9, 'priority' => 1, 'most_order' => 63, 'reviews_count' => 58, 'rating' => 2.8, 'letter' => translate('letter_d'), 'place' => 4, 'keyword' => 2, 'waits' => 'temporary_close_sorting'],
        ['scene' => 'star', 'latest_created' => 14, 'priority' => 4, 'most_order' => 25, 'reviews_count' => 19, 'rating' => 4.4, 'letter' => translate('letter_c'), 'place' => 3, 'keyword' => 4, 'waits' => 'vacation_mode_sorting'],
    ];
    $signs = ['out_of_stock_product' => translate('sold_out'), 'temporary_close_sorting' => translate('shop_closed'), 'vacation_mode_sorting' => translate('on_holiday')];
    $meanings = ['latest_created' => 'days_since_the_addition', 'priority' => 'the_number_you_gave_it', 'most_order' => 'orders', 'reviews_count' => 'reviews', 'rating' => 'stars_on_average', 'place' => 'the_first_letter_of_its_name', 'keyword' => 'how_near_it_is_to_the_word'];
@endphp
<div class="k-example" data-k-example hidden>
    <p>{{ translate('an_example') }}: @foreach ($meanings as $kind => $meaning)<span data-meaning="{{ $kind }}" hidden>{{ translate($meaning) }}</span>@endforeach</p>
    <ol>
        @foreach ($things as $thing)
            <li data-facts='@json(Arr::except($thing, ['scene']))'>
                <x-k.scene :name="$thing['scene']" :height="74" />
                <b class="k-num"></b>
                @isset($thing['waits'])<span data-waits="{{ $thing['waits'] }}" hidden>{{ $signs[$thing['waits']] }}</span>@endisset
            </li>
        @endforeach
    </ol>
</div>

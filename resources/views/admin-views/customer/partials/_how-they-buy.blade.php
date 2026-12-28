{{-- Everybody who has an account, as what grows from one ground: a seed never bought, a sprout bought once, a flower comes back, a bent one has gone quiet. Forty-four plants
     stand for all of them, and each group is the filter of the list. Expects what CustomersByTheirOrders::count() answers, and `kept`: what the list is already narrowed to. --}}
@php
    use App\Services\Customer\CustomersByTheirOrders;
    use App\Services\Staff\StaffCountryScope;

    $plants = 44;
    $names = [
        CustomersByTheirOrders::NEVER => translate('did_not_buy_yet'),
        CustomersByTheirOrders::ONCE => translate('bought_once'),
        CustomersByTheirOrders::AGAIN => translate('they_come_back'),
        CustomersByTheirOrders::QUIET => translate('quiet_for_three_months'),
    ];
    $asked = requestString('buys');
@endphp
<svg width="0" height="0" class="k-garden__seeds" aria-hidden="true" focusable="false">
    <symbol id="k-plant-never" viewBox="0 0 28 84"><path d="M14 82c-5.4-2.4-6.6-7.8-3-13 5.6 2.4 6.800 7.800 3 13z"/><path d="M14 82c.4-3.600-.4-6.200-1.600-8.200"/></symbol>
    <symbol id="k-plant-once" viewBox="0 0 28 84"><path class="is-stem" d="M14 84c.6-9-.6-17 .2-26"/><path d="M14 66c-6.200.4-10-3.400-10.400-9.600C9.800 56 13.700 59.700 14 66z"/><path d="M14.200 60c.2-6.200 4-9.800 10.200-10-.200 6.300-4 10-10.200 10z"/></symbol>
    <symbol id="k-plant-again" viewBox="0 0 28 84"><path class="is-stem" d="M14 84c1.200-18-1.200-34 0-54"/><path d="M14 68c-6.200.4-10-3.400-10.400-9.600C9.800 58 13.700 61.700 14 68z"/><path d="M14 58c.2-6.200 4-9.800 10.200-10-.200 6.300-4 10-10.200 10z"/><g class="is-petal"><ellipse cx="14" cy="11" rx="4.300" ry="6.600"/><ellipse cx="14" cy="11" rx="4.300" ry="6.600" transform="rotate(72 14 18.500)"/><ellipse cx="14" cy="11" rx="4.300" ry="6.600" transform="rotate(144 14 18.500)"/><ellipse cx="14" cy="11" rx="4.300" ry="6.600" transform="rotate(216 14 18.500)"/><ellipse cx="14" cy="11" rx="4.300" ry="6.600" transform="rotate(288 14 18.500)"/></g><circle class="is-heart" cx="14" cy="18.500" r="3"/></symbol>
    <symbol id="k-plant-quiet" viewBox="0 0 28 84"><path class="is-stem" d="M17 84c-1-16 3.400-30 .4-42C15.600 34.600 8.600 34 7.400 41"/><path d="M17.200 68c-5 3.200-9 2-11.200-2.600 5-2.800 8.900-1.700 11.200 2.600z"/><path class="is-petal" d="M7.400 41c-4.200 1.600-5.800 5.600-4.400 11.400 2.600-.8 3.800-2.200 4.200-4.400.8 2.400 2.200 3.600 4.800 4C12.700 46.800 11.200 42.600 7.400 41z"/><path class="is-petal" d="M20.500 82.500c2-2.200 4.200-2.400 6.200-.8"/></symbol>
</svg>
<nav class="k-garden" aria-label="{{ translate('how_the_customers_buy') }}" @if ($asked) data-k-asked @endif>
    @foreach ($names as $standing => $name)
        @php
            $count = $howManyBuy[$standing];
            $share = $count ? max(1, (int) round($count / max(1, $howManyBuy['all']) * $plants)) : 0;
            $isAsked = $asked === $standing;
        @endphp
        <a class="k-garden__bed is-{{ $standing }}" style="--k-share:{{ max(1, $share) }}" @if ($isAsked) aria-current="true" @endif
           href="{{ route('admin.customer.list', $isAsked ? $kept : ['buys' => $standing] + $kept) }}">
            <span class="k-garden__plants" aria-hidden="true">
                @for ($plant = 0; $plant < $share; $plant++)<svg viewBox="0 0 28 84" preserveAspectRatio="xMidYMax meet" style="--k-i:{{ $plant }}"><use href="#k-plant-{{ $standing }}"/></svg>@endfor
            </span>
            <span class="k-garden__said"><b class="k-num" data-k-count="{{ $count }}">{{ number_format($count) }}</b> <span>{{ $name }}</span></span>
        </a>
    @endforeach
</nav>
@if (app(StaffCountryScope::class)->restricts())
    <p class="k-garden__note">{{ translate('counted_from_the_orders_of_your_countries') }}</p>
@endif

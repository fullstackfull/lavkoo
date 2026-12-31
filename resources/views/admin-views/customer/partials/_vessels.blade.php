{{-- What the customer holds, one figure for every country that keeps a balance of its own and one for the countries that share a balance, which is the only one while none is
     listed. The first one that holds something is the vessel, the others are written under it. The shared one belongs to no one country, so a restricted employee is shown neither (G-07). Expects `held` (App\Services\Customer\WhatACustomerHolds). --}}
@php $shapes = ['wallet' => 'M20 4h24v13c0 5 14 9 14 25v26a8 8 0 0 1-8 8H14a8 8 0 0 1-8-8V42c0-16 14-20 14-25z', 'points' => 'M24 4h16v16a29 29 0 1 1-16 0z']; @endphp
<section class="k-holds" aria-labelledby="k-holds-title">
    <h2 class="k-title" id="k-holds-title">{{ translate('what_they_hold') }}</h2>
    @foreach (['wallet' => translate('Wallet Balance'), 'points' => translate('Loyalty point')] as $kind => $label)
        @php
            $first = array_search(false, array_column($held[$kind], 'isNothing'), true) ?: 0;
            $lead = $held[$kind][$first];
        @endphp
        <div class="k-holds__one is-{{ $kind }}" data-k-holds="{{ $kind }}">
            <svg viewBox="0 0 64 80" aria-hidden="true" data-k-fills style="--k-empty: {{ round((1 - ($lead['left'] ?? 0)) * 66, 1) }}px">
                <clipPath id="k-holds-{{ $kind }}"><path d="{{ $shapes[$kind] }}" /></clipPath>
                <g clip-path="url(#k-holds-{{ $kind }})"><path class="k-holds__level" d="M-10 13 q21 -3 42 0 t42 0 V90 H-10z" /></g>
                <path class="k-holds__glass" d="{{ $shapes[$kind] }}" /><path class="k-holds__lip" d="{{ $kind === 'wallet' ? 'M17 4h30' : 'M21 4h22' }}" />
            </svg>
            <div>
                <p class="k-holds__label">{{ $label }}{{ $lead['where'] ? ' - ' . $lead['where'] : '' }}</p>
                <p class="k-holds__figure k-num">{{ $lead['says'] }}</p>
                @if ($lead['left'] !== null)
                    <p class="k-holds__left">{{ translate('still_there_of_all_that_came_in') . ': ' . percentInFigures(figure: number_format($lead['left'] * 100)) }}</p>
                @elseif ($lead['isNothing'])
                    <p class="k-holds__left">{{ translate('nothing_ever_came_in') }}</p>
                @endif
                @foreach (array_diff_key($held[$kind], [$first => 0]) as $purse)
                    <p class="k-holds__own"><span>{{ $purse['where'] ?? translate('the_other_countries') }}</span> <b class="k-num">{{ $purse['says'] }}</b></p>
                @endforeach
@if ($kind === 'points' && in_array(true, array_column($held['points'], 'isBelowZero'), true))
                <p class="k-holds__owed" data-k-owed><x-k.icon name="info" :size="16" /> <span>{{ translate('a_refund_took_back_more_points_than_the_customer_still_had') }}</span></p>
@endif
            </div>
        </div>
    @endforeach
</section>

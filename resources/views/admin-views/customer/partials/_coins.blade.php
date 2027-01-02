{{-- What went into the wallets, in stacks of coins above the counter, and what came out of them, in stacks below it: one currency at a time, because they are never added
     together. Expects $flow of App\Services\Customer\WhatFlowedThroughTheWallets and $isWhole, whether nothing narrows it. --}}
@use('App\Services\Customer\WhatFlowedThroughTheWallets')
@php
    $time = $flow['time'];
    $places = array_keys($time->columns);
@endphp
<section class="k-coins" data-k-coins aria-label="{{ translate('what_came_into_the_wallets_and_what_went_out') }}">
    @if (count($flow['moneys']) > 1)
        <div class="k-coins__moneys" role="tablist" aria-label="{{ translate('Currency') }}">
            @foreach ($flow['moneys'] as $money)
                <button type="button" role="tab" id="coins-of-{{ $money['currency'] }}" aria-controls="counter-of-{{ $money['currency'] }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" @unless ($loop->first) tabindex="-1" @endunless>
                    <bdi>{{ $money['currency'] }}</bdi>
                    <span class="k-num">{{ $money['says']['left'] }}</span>
                </button>
            @endforeach
        </div>
    @endif

    @foreach ($flow['moneys'] as $money)
        <div class="k-counter" id="counter-of-{{ $money['currency'] }}" @if (count($flow['moneys']) > 1) role="tabpanel" aria-labelledby="coins-of-{{ $money['currency'] }}" @endif
             @unless ($loop->first) hidden @endunless style="--k-columns: {{ count($places) }}">
            <div class="k-counter__said is-came">
                <p>{{ translate('came_in') }}</p>
                <b class="k-num">{{ $money['says']['came'] }}</b>
                <ul>
                    @foreach ($money['cameFrom'] as $source => $sum)
                        <li><i class="k-coin" data-k-from="{{ $source }}"></i><span>{{ WhatFlowedThroughTheWallets::nameOf($source) }}</span><span class="k-num">{{ $sum }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div @class(['k-counter__said is-left', 'is-short' => $money['isShort']])>
                <p>{{ $isWhole ? translate('stays_in_the_wallets') : translate('difference') }}</p>
                <b class="k-num">{{ $money['says']['left'] }}</b>
            </div>
            <div class="k-counter__said is-went">
                <p>{{ translate('went_out') }}</p>
                <b class="k-num">{{ $money['says']['went'] }}</b>
                <ul>
                    @foreach ($money['wentTo'] as $source => $sum)
                        <li><i class="k-coin" data-k-from="{{ $source }}"></i><span>{{ WhatFlowedThroughTheWallets::nameOf($source) }}</span><span class="k-num">{{ $sum }}</span></li>
                    @endforeach
                </ul>
            </div>
            <ol class="k-counter__top">
                @foreach ($places as $place)
                    @php($column = $money['columns'][$place])
                    <li style="--k-i: {{ $place }}" @if ($column) tabindex="0" data-k-tip="{{ $time->wholeNameOf($place) }}" data-k-tip-note="{{ translate('came_in') }} {{ $column['says']['came'] }}{{ session('direction') === 'rtl' ? '،' : ',' }} {{ translate('went_out') }} {{ $column['says']['went'] }}" @endif>
                        <span class="k-counter__stack is-up" aria-hidden="true">@foreach ($column['came'] ?? [] as $source => $coins)<i class="k-coin{{ $coins ? '' : ' is-thin' }}" data-k-from="{{ $source }}" style="--k-many: {{ max(1, $coins) }}"></i>@endforeach</span>
                        <span class="k-counter__name"><span>{{ $time->isNamed($place) ? $time->nameOf($place) : '' }}</span>@if ($time->belongsTo($place))<small>{{ $time->belongsTo($place) }}</small>@endif</span>
                        <span class="k-counter__stack is-down" aria-hidden="true">@foreach ($column['went'] ?? [] as $source => $coins)<i class="k-coin{{ $coins ? '' : ' is-thin' }}" data-k-from="{{ $source }}" style="--k-many: {{ max(1, $coins) }}"></i>@endforeach</span>
                        @if ($column)<span class="visually-hidden">{{ translate('came_in') }} {{ $column['says']['came'] }}, {{ translate('went_out') }} {{ $column['says']['went'] }}</span>@endif
                    </li>
                @endforeach
            </ol>
            <p class="k-counter__worth"><i class="k-coin" aria-hidden="true"></i>{{ translate('one_coin_is') }} <span class="k-num">{{ $money['says']['coin'] }}</span></p>
        </div>
    @endforeach
</section>

@extends('layouts.vendor.app')

@section('title', translate('money_between_you_and') . ' ' . $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])

@section('content')
    @php
        $lines = \App\Services\Delivery\RidersOfAShop::linesOf(account: $riderAccount ?? null, rider: $deliveryMan, withdrawable: (float) $withdrawAbleBalance);
        $money = static fn (array $line, float $amount): string => riderMoney(currencyCode: $line['is_platform_money'] ? null : $line['currency_code'], amount: $amount);
        $holds = $lines->contains(static fn (array $line): bool => $line['cash_in_hand'] > 0);
        $isOwed = $lines->contains(static fn (array $line): bool => $line['current_balance'] > 0);
        $name = $deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'];
    @endphp
    <x-k.area name="team" />
    <x-k.area name="shop-riders" />

    <div class="content container-fluid">
        @include('vendor-views.delivery-man.partials._file')

        <section class="k-counter k-night" id="order_stats">
            <div class="k-counter__shop" aria-hidden="true"><svg viewBox="0 0 64 74"><path class="is-wall" d="M6 74V24h52v50z"/><path class="is-awning" d="M3 12h58l3 13c0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0z"/><path class="is-door" d="M23 74V50c0-14 18-14 18 0v24z"/></svg></div>
            <article class="k-counter__cash">
                <div class="k-counter__thing" aria-hidden="true">@include('admin-views.delivery-man.partials._satchel', ['isFull' => $holds])</div>
                <h2>{{ translate('they_bring_you') }}</h2>
                @foreach ($lines as $line)<strong @class(['k-num', 'is-none' => $line['cash_in_hand'] <= 0])>{{ $money($line, $line['cash_in_hand']) }}</strong>@endforeach
                <p>{{ translate($holds ? 'cash_your_customers_paid_at_the_door' : 'they_hold_none_of_your_cash') }}</p>
                @if ($holds)<a href="{{ route('vendor.delivery-man.wallet.cash-collect', ['id' => $deliveryMan->id]) }}" class="k-btn k-btn--primary">{{translate('collect_cash')}}</a>@endif
            </article>
            <article class="k-counter__pay">
                <div class="k-counter__thing" aria-hidden="true"><svg class="k-lane__packet" viewBox="0 0 120 96">@if ($isOwed)<path class="is-note" d="M20 8h80v60H20z"/><circle class="is-coin" cx="60" cy="26" r="10"/>@endif<path class="is-back" d="M8 34h104v56H8z"/><path class="is-front" d="M8 34l52 34 52-34v56H8z"/></svg></div>
                <h2>{{ translate('you_pay_them') }}</h2>
                @foreach ($lines as $line)<strong @class(['k-num', 'is-none' => $line['current_balance'] <= 0])>{{ $money($line, $line['current_balance']) }}</strong>@endforeach
                <p>{{ translate($isOwed ? 'fees_of_their_deliveries_not_paid_out_yet' : 'every_fee_is_paid_out') }}</p>
                @if ($lines->sum('pending_withdraw') > 0 && app(\App\Services\Marketplace\OpenDoors::class)->named('vendor.delivery-man.withdraw.index'))<a href="{{ route('vendor.delivery-man.withdraw.index', ['status' => 'pending']) }}" class="k-btn k-btn--secondary">{{ translate('answer_their_request') }}</a>@endif
            </article>
            <div class="k-counter__rider" aria-hidden="true"><x-k.avatar :name="$name" :src="$deliveryMan['image'] ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null" /></div>
        </section>

        <section class="k-share-out">
            <h2>{{ translate('all_they_ever_earned_with_you') }}</h2>
            @foreach ($lines as $line)
                @php
                    $slices = [
                        ['paid', translate('total_withdrawn'), $line['total_withdraw']],
                        ['asked', translate($line['pending_withdraw'] < 0 ? 'taken_off_their_requests_beyond_what_they_asked_for' : 'pending_withdraw'), abs($line['pending_withdraw'])],
                        ['free', translate('withdrawable_balance'), $line['withdrawable_balance']],
                        ['kept', translate('waits_until_the_cash_is_handed_over'), max(0, $line['current_balance'] - $line['pending_withdraw'] - $line['withdrawable_balance'])],
                    ];
                @endphp
                <div class="k-share-out__one">
                    <b class="k-num">{{ $money($line, $line['total_earn']) }}</b>
                    <div class="k-share-out__cloth" aria-hidden="true">@foreach ($slices as [$kind, , $sum])@if ($sum > 0)<i class="is-{{ $kind }}" style="--k-sum:{{ round($sum, 2) }}"></i>@endif @endforeach</div>
                    <dl>@foreach ($slices as [$kind, $label, $sum])@if ($kind !== 'kept' || $sum > 0)<div class="is-{{ $kind }}"><dt>{{ $label }}</dt><dd class="k-num">{{ $money($line, $sum) }}</dd></div>@endif @endforeach</dl>
                </div>
            @endforeach
        </section>

        <section class="k-paid-to">
            <div>
                <h2>{{ translate('where_they_are_paid') }}</h2>
                <p>{{ $deliveryMan->account_no ? translate('they_wrote_this_account_in_their_app_themselves') : translate('they_have_not_written_an_account_in_their_app_yet') }}</p>
                @if (app(\App\Services\Marketplace\OpenDoors::class)->named('vendor.delivery-man.withdraw.index'))<a href="{{ route('vendor.delivery-man.withdraw.index') }}">{{ translate('requests_to_be_paid') }}</a>@endif
            </div>
            <div @class(['k-bankcard', 'k-night' => $deliveryMan->account_no, 'is-blank' => !$deliveryMan->account_no])>
                <b dir="auto">{{ $deliveryMan->bank_name ?? translate('no_bank_yet') }}</b>
                @if ($deliveryMan->account_no)<span class="k-bankcard__number" dir="ltr" aria-label="{{ translate('account_no') }}">{{ $deliveryMan->account_no }}</span>@endif
                @if ($deliveryMan->holder_name || $deliveryMan->branch)
                    <dl>
                        @if ($deliveryMan->holder_name)<div><dt>{{ translate('holder_name') }}</dt><dd dir="auto">{{ $deliveryMan->holder_name }}</dd></div>@endif
                        @if ($deliveryMan->branch)<div><dt>{{ translate('branch') }}</dt><dd dir="auto">{{ $deliveryMan->branch }}</dd></div>@endif
                    </dl>
                @endif
            </div>
        </section>
    </div>
@endsection

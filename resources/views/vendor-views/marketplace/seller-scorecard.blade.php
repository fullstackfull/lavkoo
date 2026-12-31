@extends('layouts.vendor.app')

@section('title', translate('performance'))

@php
    use App\Services\Marketplace\WhatATierBrings;

    $pct = fn ($v) => percentInFigures(figure: number_format(((float) $v) * 100, 1));
    [$scene, $verdict, $why] = match ($marks['tier']) {
        'good' => ['star', translate('your_shop_is_doing_well'), translate('every_mark_stands_in_its_good_zone')],
        'watch' => ['hourglass', translate('your_shop_is_being_watched'), translate('some_marks_left_their_good_zone_bring_them_back')],
        'at_risk' => ['candle_out', translate('your_shop_is_at_risk'), translate('some_marks_are_far_from_their_good_zone')],
        default => ['shelf', translate('it_is_too_early_to_say'), translate('the_dials_start_with_your_first_orders')],
    };
    $orders = (int) $marks['orders_total'];
    $onTheWay = max(0, $orders - $marks['delivered'] - $marks['canceled'] - $marks['returned'] - $marks['failed']);
    $ends = [
        'delivered' => [translate('delivered'), $marks['delivered']],
        'open' => [translate('still_on_their_way'), $onTheWay],
        'canceled' => [translate('cancelled'), $marks['canceled']],
        'returned' => [translate('returned'), $marks['returned']],
        'failed' => [translate('could_not_be_delivered'), $marks['failed']],
    ];
    $rates = [
        'cancellation' => [translate('share_of_cancelled_orders'), $marks['cancellation_rate'], translate('look_through_your_stock_before_you_offer_a_product')],
        'return' => [translate('return_rate'), $marks['return_rate'], translate('let_pictures_and_descriptions_say_exactly_what_comes')],
        'refund' => [translate('refund_rate'), $marks['refund_rate'], translate('answer_a_complaint_early_before_it_becomes_a_refund')],
    ];
@endphp

@section('content')
    <x-k.area name="shop-self" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('performance')" :subtitle="translate('how_your_store_is_doing_on_the_metrics_that_matter')" />

        <section class="k-howitis is-{{ $marks['tier'] }}">
            <x-k.scene :name="$scene" :height="132" />
            <div>
                <h2>{{ $verdict }}</h2>
                <p>{{ $why }}</p>
                @if ($brings['newProducts'] === WhatATierBrings::LOOKED_AT)<p><b>{{ translate('until_your_marks_are_better_every_new_product_is_looked_at_before_it_is_on_sale') }}</b></p>@endif
                @if ($brings['newProducts'] === WhatATierBrings::NONE)<p><b>{{ translate('the_platform_takes_no_new_products_of_your_shop_until_its_marks_are_better') }}</b></p>@endif
                @if ($brings['days'] > 0)<p>{{ translate('days_an_earning_is_held_until_your_marks_are_better') }}: <b class="k-num">{{ $brings['days'] }}</b></p>@endif
            </div>
        </section>

        <ul class="k-dials">
            @foreach ($rates as $mark => [$name, $rate, $advice])
                @php
                    $end = max($lines['at_risk'][$mark] * 1.7, $rate * 1.12, .01);
                @endphp
                @include('vendor-views.marketplace.partials._dial', ['name' => $name, 'said' => $pct($rate), 'at' => $rate / $end, 'watch' => $lines['watch'][$mark] / $end, 'risk' => $lines['at_risk'][$mark] / $end,
                    'falls' => false, 'state' => $over[$mark] ?? '', 'good' => translate('good_until'), 'line' => $pct($lines['watch'][$mark]), 'advice' => $advice])
            @endforeach
            @include('vendor-views.marketplace.partials._dial', ['name' => translate('rating') . ' (' . number_format($marks['review_count']) . ')', 'said' => $marks['avg_rating'] !== null ? number_format($marks['avg_rating'], 2) : '–',
                'at' => ($marks['avg_rating'] ?? 0) / 5, 'watch' => $lines['watch']['rating'] / 5, 'risk' => $lines['at_risk']['rating'] / 5,
                'falls' => true, 'state' => $over['rating'] ?? '', 'good' => translate('good_from'), 'line' => number_format($lines['watch']['rating'], 1), 'advice' => translate('answer_every_review_and_repair_what_two_of_them_name')])
            @php
                $strikesEnd = max($lines['at_risk']['strikes'] + 1, $marks['moderation_strikes'] + 1);
            @endphp
            @include('vendor-views.marketplace.partials._dial', ['name' => translate('strikes_of_the_moderation'), 'said' => $marks['moderation_strikes'], 'at' => ($marks['moderation_strikes'] + .25) / $strikesEnd,
                'watch' => ($lines['watch']['strikes'] - .25) / $strikesEnd, 'risk' => ($lines['at_risk']['strikes'] - .25) / $strikesEnd,
                'falls' => false, 'state' => $over['strikes'] ?? '', 'good' => translate('good_is_none_at_all'), 'line' => null, 'advice' => translate('correct_the_products_that_were_sent_back')])
        </ul>

        @if ($orders > 0)
            <section class="k-ended" aria-labelledby="k-ended-name">
                <h2 id="k-ended-name"><b class="k-num">{{ $pct($marks['fulfillment_rate']) }}</b> {{ translate('of_the_orders_arrived') }}</h2>
                <p class="k-ended__way" aria-hidden="true">
                    @foreach ($ends as $end => [$name, $count])@if ($count > 0)<i class="is-{{ $end }}" style="--k-part: {{ $count }}"></i>@endif @endforeach
                </p>
                <dl>
                    <div><dt>{{ translate('orders') }}</dt><dd class="k-num">{{ number_format($orders) }}</dd></div>
                    @foreach ($ends as $end => [$name, $count])
                        @if ($count > 0)<div class="is-{{ $end }}"><dt>{{ $name }}</dt><dd class="k-num">{{ number_format($count) }}</dd></div>@endif
                    @endforeach
                </dl>
            </section>
        @endif

        <p class="k-scorefoot">
            <span>{{ translate('a_high_cancellation_return_or_refund_rate_or_moderation_strikes_move_your_store_from_good_to_watch_to_at_risk') }}.</span>
            <a href="{{ route('vendor.business-settings.seller-verification.index') }}">{{ translate('account_verification') }}: <b>{{ translate($marks['kyc_status']) }}</b></a>
        </p>
    </div>
@endsection

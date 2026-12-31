{{--
    What this order is worth to the seller, as the foot of its receipt.

    The same two services the seller app reads, so the panel and the app cannot
    disagree about a margin. Where the marketplace has not booked the earning yet
    this says so and shows no figure: a seller reads "you receive" as what will
    land in their account, so it may only come from the record that will pay them.
--}}
@if($sellerEarning)
    <section class="k-earns" aria-labelledby="k-earns-name">
        <h3 id="k-earns-name">{{ translate('what_you_earn_from_it') }}</h3>
        @if(!is_null($sellerEarning['seller_receives']))
            <p class="k-earns__sum"><small>{{ translate('You_receive') }}</small> <b class="k-num">{{ orderMoney(order: $order, amount: $sellerEarning['seller_receives']) }}</b></p>
        @else
            <p class="k-earns__none">{{ translate('The_marketplace_has_not_recorded_the_earning_for_this_order_yet') }}</p>
        @endif
        <table class="k-order__sums">
            <tbody>
            <tr><td>{{ translate('items_total') }}</td><td>{{ orderMoney(order: $order, amount: $sellerEarning['items']['price']) }}</td></tr>
            @if($sellerEarning['items']['discount'] > 0)
                <tr><td>{{ translate('Discount') }}</td><td><bdi dir="ltr">- {{ orderMoney(order: $order, amount: $sellerEarning['items']['discount']) }}</bdi></td></tr>
            @endif
            @if(!is_null($sellerEarning['commission_amount']))
                <tr>
                    <td>{{ translate('Marketplace_commission') }}
                        {{-- The rule that charged, not just the amount it took. --}}
                        @foreach($sellerEarning['commission_rules'] as $rule)
                            @if($rule['label'])<small>{{ $rule['label'] }} @if(!is_null($rule['percentage']))<bdi class="k-num" dir="ltr">{{ percentInFigures(figure: rtrim(rtrim(number_format($rule['percentage'], 2), '0'), '.')) }}</bdi>@endif</small>@endif
                        @endforeach
                    </td>
                    <td><bdi dir="ltr">- {{ orderMoney(order: $order, amount: $sellerEarning['commission_amount']) }}</bdi></td>
                </tr>
            @endif
            @foreach($sellerEarning['discounts'] ?? [] as $discount)
                @php($nameOfTheDiscount = translate($discount['source'] === 'set' ? 'set_discount' : 'coupon_Discount'))
                @if($discount['paid_by_the_platform'] > 0)
                    <tr class="is-good"><td>{{ $nameOfTheDiscount }}: {{ translate('paid_by_the_platform') }}</td><td>{{ orderMoney(order: $order, amount: $discount['paid_by_the_platform']) }}</td></tr>
                @endif
                @if($discount['paid_by_the_shop'] > 0)
                    <tr><td>{{ $nameOfTheDiscount }}: {{ translate('paid_by_your_shop') }}</td><td>{{ orderMoney(order: $order, amount: $discount['paid_by_the_shop']) }}</td></tr>
                @endif
            @endforeach
            </tbody>
            @if(count($sellerEarning['ledger']))
                <tbody class="k-earns__booked">
                <tr><th colspan="2" scope="rowgroup">{{ translate('booked_to_your_balance') }}</th></tr>
                @foreach($sellerEarning['ledger'] as $entry)
                    <tr>
                        <td>{{ translate($entry['entry_type']) }}
                            @if($entry['status'] === 'pending' && $entry['available_at'])
                                {{-- When a pending earning becomes withdrawable: the most asked question about a seller's balance. --}}
                                <small>{{ translate('Available_on') }} {{ dateForItsReaders($entry['available_at'], 'j M Y') }}</small>
                            @endif
                        </td>
                        <td><bdi dir="ltr">{{ $entry['credit'] > 0 ? '' : '- ' }}{{ orderMoney(order: $order, amount: $entry['credit'] > 0 ? $entry['credit'] : $entry['debit']) }}</bdi></td>
                    </tr>
                @endforeach
                </tbody>
            @endif
            @if($sellerEarning['items']['tax'] > 0)
                {{-- Not in the sum above: the settlement books the tax to the shop beside what it earned. --}}
                <tbody class="k-earns__beside"><tr><td>{{ translate('Tax') }} <small>{{ translate('tax_is_booked_to_your_shop_beside_this_sum') }}</small></td><td>{{ orderMoney(order: $order, amount: $sellerEarning['items']['tax']) }}</td></tr></tbody>
            @endif
        </table>
    </section>
@endif

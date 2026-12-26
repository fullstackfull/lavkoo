@php($borneDiscounts = app(\App\Services\DiscountShares\WhoBoreTheDiscounts::class)->recordedOf(order: $order))
@foreach($borneDiscounts as $source => $borne)
    <tr>
        <td class="text-start text-dark ps-3">
            <span class="fs-12">{{ translate($source === 'set' ? 'set_discount' : 'coupon_Discount') }}: {{ translate('paid_by_the_platform') }}</span>
        </td>
        <td class="text-end text-dark"><span class="fs-12">{{ orderMoney(order: $order, amount: $borne['platform']) }}</span></td>
    </tr>
    @if($order['seller_is'] === 'seller')
        <tr>
            <td class="text-start text-dark ps-3">
                <span class="fs-12">{{ translate($source === 'set' ? 'set_discount' : 'coupon_Discount') }}: {{ translate('paid_by_the_shop') }}</span>
            </td>
            <td class="text-end text-dark"><span class="fs-12">{{ orderMoney(order: $order, amount: $borne['shop']) }}</span></td>
        </tr>
    @endif
@endforeach

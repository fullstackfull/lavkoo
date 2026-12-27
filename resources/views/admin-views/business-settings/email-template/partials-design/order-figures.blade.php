@use('App\Utils\OrderManager')
@php
    if (isset($data['order'])) {
        $summary = OrderManager::getOrderTotalPriceSummary(order: $data['order']);
        $money = static fn (mixed $amount): string => webCurrencyConverter(amount: $amount);
    } else {
        $summary = ['itemPrice' => 500, 'itemDiscount' => 50, 'couponDiscount' => 0, 'referAndEarnDiscount' => 0, 'extraDiscount' => 0, 'taxTotal' => 25, 'shippingTotal' => 0, 'deliveryFeeDiscount' => 0, 'totalAmount' => 475];
        $money = static fn (mixed $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode());
    }
    $extraDiscount = $summary['extraDiscount'] - $summary['deliveryFeeDiscount'];
    $figures = [
        translate('item_price') => $money($summary['itemPrice']),
        translate('item_discount') => '-' . $money($summary['itemDiscount']),
        translate('sub_total') => $money($summary['itemPrice'] - $summary['itemDiscount']),
        translate('coupon_discount') => '-' . $money($summary['couponDiscount']),
        ...($summary['referAndEarnDiscount'] > 0 ? [translate('referral_discount') => '-' . $money($summary['referAndEarnDiscount'])] : []),
        ...($extraDiscount > 0 ? [translate('extra_discount') => '-' . $money($extraDiscount)] : []),
        translate('vat/Tax') => $money($summary['taxTotal']),
        translate('delivery_fee') => $money($summary['shippingTotal'] - $summary['deliveryFeeDiscount']),
    ];
@endphp
<div class="{{ $template['order_information_status'] == 1 ? '' : 'd-none' }}" id="order-information">
    <table class="lk-mail-rows">
        <thead>
            <tr>
                <th>{{ translate('product') }}</th>
                <th class="lk-mail-end">{{ translate('price') }}</th>
            </tr>
        </thead>
        <tbody>
            @if(isset($data['order']))
                @foreach($data['order']->details as $detail)
                    @php($productDetails = $detail?->productAllStatus ?? json_decode($detail->product_details))
                    <tr>
                        <td>
                            {{ $productDetails->name }}
                            <div class="lk-mail-quiet"><span dir="ltr">&times; {{ $detail['qty'] }}</span>@if($detail['variant']) &middot; {{ $detail['variant'] }}@endif</div>
                        </td>
                        <td class="lk-mail-end lk-mail-strong">{{ webCurrencyConverter(amount: $detail['price'] * $detail['qty']) }}</td>
                    </tr>
                @endforeach
            @else
                <tr>
                    <td>
                        {{ translate('The school of life - emotional baggage tote bag - canvas tote bag (navy) x 1') }}
                    </td>
                    <td class="lk-mail-end lk-mail-strong">{{ $money(500) }}</td>
                </tr>
            @endif
        </tbody>
    </table>
    <table class="lk-mail-sums">
        <tbody>
            @foreach($figures as $name => $figure)
                <tr>
                    <td>{{ $name }}</td>
                    <td class="lk-mail-end"><span dir="ltr">{{ $figure }}</span></td>
                </tr>
            @endforeach
            <tr class="lk-mail-total">
                <td>{{ translate('Total') }}</td>
                <td class="lk-mail-end"><span dir="ltr">{{ isset($data['order']) ? webCurrencyConverter(amount: $summary['totalAmount']) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $summary['totalAmount']), currencyCode: getCurrencyCode()) }}</span></td>
            </tr>
        </tbody>
    </table>
</div>

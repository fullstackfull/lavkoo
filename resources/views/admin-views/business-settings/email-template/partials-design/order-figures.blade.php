{{-- The receipt of an order: its goods with their photographs, what was taken off and added, and what it comes to. A deduction of nothing is no line. Without an order it is the example the panel shows. --}}
@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\LetterLook')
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
        ...($summary['itemDiscount'] > 0 ? [
            translate('item_discount') => '-' . $money($summary['itemDiscount']),
            translate('sub_total') => $money($summary['itemPrice'] - $summary['itemDiscount']),
        ] : []),
        ...($summary['couponDiscount'] > 0 ? [translate('coupon_discount') => '-' . $money($summary['couponDiscount'])] : []),
        ...($summary['referAndEarnDiscount'] > 0 ? [translate('referral_discount') => '-' . $money($summary['referAndEarnDiscount'])] : []),
        ...($extraDiscount > 0 ? [translate('extra_discount') => '-' . $money($extraDiscount)] : []),
        translate('vat/Tax') => $money($summary['taxTotal']),
        translate('delivery_fee') => $money($summary['shippingTotal'] - $summary['deliveryFeeDiscount']),
    ];
@endphp
@unless(isset($data['send-mail']) && $template['order_information_status'] != 1)
<div class="{{ $template['order_information_status'] == 1 ? '' : 'd-none' }}" id="order-information">
    <table {{ LetterLook::table() }}>
        @if(isset($data['order']))
            @foreach($data['order']->details as $detail)
                @php($productDetails = $detail?->productAllStatus ?? json_decode($detail->product_details))
                <tr>
                    <td width="64" {{ LetterLook::of(part: 'photo-place') }}><img src="{{ getStorageImages(path: $detail?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" width="64" height="72" alt="" {{ LetterLook::of(part: 'photo') }}></td>
                    <td {{ LetterLook::of(part: 'goods') }}>
                        <span dir="auto">{{ $productDetails->name }}</span><br>
                        <span {{ LetterLook::of(part: 'detail') }}><span dir="ltr">&times; {{ $detail['qty'] }}</span>@if($detail['variant'])&nbsp;&nbsp;&nbsp;<bdi>{{ $detail['variant'] }}</bdi>@endif</span>
                    </td>
                    <td {{ LetterLook::of(part: 'goods-price') }}><span dir="ltr">{{ webCurrencyConverter(amount: $detail['price'] * $detail['qty']) }}</span></td>
                </tr>
            @endforeach
        @else
            <tr>
                <td width="64" {{ LetterLook::of(part: 'photo-place') }}><img src="{{ LetterBrand::example() }}" width="64" height="72" alt="" {{ LetterLook::of(part: 'photo') }}></td>
                <td {{ LetterLook::of(part: 'goods') }}>{{ translate('letter_example_product') }}<br><span {{ LetterLook::of(part: 'detail') }}><span dir="ltr">&times; 1</span></span></td>
                <td {{ LetterLook::of(part: 'goods-price') }}><span dir="ltr">{{ $money(500) }}</span></td>
            </tr>
        @endif
    </table>
    <table {{ LetterLook::table() }}>
        <tr><td height="10" {{ LetterLook::of(part: 'air') }}>&nbsp;</td></tr>
        <tr><td {{ LetterLook::of(part: 'ruled') }}>&nbsp;</td></tr>
        <tr><td height="10" {{ LetterLook::of(part: 'air') }}>&nbsp;</td></tr>
    </table>
    <table {{ LetterLook::table() }}>
        @foreach($figures as $name => $figure)
            <tr>
                <td {{ LetterLook::of(part: 'line-name') }}>{{ $name }}</td>
                <td {{ LetterLook::of(part: 'line-says') }}><span dir="ltr">{{ $figure }}</span></td>
            </tr>
        @endforeach
        <tr>
            <td {{ LetterLook::of(part: 'sum-name') }}>{{ translate('Total') }}</td>
            <td {{ LetterLook::of(part: 'sum') }}><span dir="ltr">{{ isset($data['order']) ? webCurrencyConverter(amount: $summary['totalAmount']) : setCurrencySymbol(amount: usdToDefaultCurrency(amount: $summary['totalAmount']), currencyCode: getCurrencyCode()) }}</span></td>
        </tr>
    </table>
</div>
@endunless

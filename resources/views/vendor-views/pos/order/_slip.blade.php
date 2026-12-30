{{-- The receipt of a sale as the customer took it away, with the goods on it as pictures. Expects $order and $sums. --}}
@use('App\Services\Notification\LetterBrand')
@php
    $isOfThePlatform = $order->seller_is == 'admin';
    $shop = $isOfThePlatform ? null : $order->seller?->shop;
    $picture = LetterBrand::firstDrawable(pictures: [$isOfThePlatform ? getInHouseShopConfig(key: 'image_full_url') : $shop?->image_full_url], isInABrowser: true);
    $isPaid = $order->payment_status == 'paid';
@endphp
<div class="k-slip__out" id="printableArea">
    <article class="k-slip__paper" aria-label="{{ translate('receipt_of_the_sale') }}">
        <header>
            @if ($picture)
                <img src="{{ $picture }}" alt="">
            @endif
            @if ($isOfThePlatform)
                <b dir="auto">{{ getInHouseShopConfig(key: 'name') }}</b>
            @elseif ($shop)
                <b dir="auto">{{ $shop->name }}</b>
                <span dir="auto">{{ $shop->address }}</span>
                <span class="k-num" dir="ltr">{{ $shop->contact }}</span>
            @else
                <b>{{ translate('no_shop_found') }}</b>
            @endif
            <em @class(['is-owed' => !$isPaid])>{{ translate($isPaid ? 'paid' : 'unpaid') }}</em>
        </header>

        <ul>
            @foreach ($order['details'] ?? [] as $detail)
                @php($sold = json_decode((string) $detail['product_details'], true))
                @if ($sold)
                    @php($isGone = $detail->productAllStatus === null)
                    <li @class(['is-gone' => $isGone])>
                        <img src="{{ getStorageImages(path: $detail->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="52" height="58" loading="lazy">
                        <span>
                            <a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$sold['id'] ?? '']) }}" @endif dir="auto">{{ $detail->productAllStatus?->nameForItsReader() ?? $sold['name'] ?? '' }}</a>
                            @if (!empty($detail['variant']))<small dir="auto">{{ $detail['variant'] }}</small>@endif
                            <small class="k-num" dir="ltr">{{ $detail['qty'] }} × {{ orderMoney(order: $order, amount: $detail['price']) }}</small>
                            @if ($detail['discount'] > 0)<small>{{ translate('discount') }} <span class="k-num" dir="ltr">- {{ orderMoney(order: $order, amount: $detail['discount']) }}</span></small>@endif
                            @if ($isGone)<small class="is-bad">{{ translate('This_product_has_been_deleted') }}</small>@endif
                            @if (($sold['digital_product_type'] ?? '') == 'ready_after_sell')
                                <button type="button" class="k-btn k-btn--{{ $detail->digital_file_after_sell ? 'secondary' : 'primary' }} k-btn--sm" data-toggle="modal" data-target="#fileUploadModal-{{ $detail['id'] }}"><x-k.icon :name="$detail->digital_file_after_sell ? 'check' : 'upload'" :size="15" /> {{ translate('File_Upload') }}</button>
                            @endif
                        </span>
                        <b class="k-num">{{ orderMoney(order: $order, amount: $detail['price'] * $detail['qty'] - $detail['discount']) }}</b>
                    </li>
                @endif
            @endforeach
        </ul>

        <dl>
            <div><dt>{{ translate('item_price') }}</dt><dd class="k-num">{{ orderMoney(order: $order, amount: $sums['itemPrice']) }}</dd></div>
            @if($sums['itemDiscount'] > 0)
                <div><dt>{{ translate('item_discount') }}</dt><dd class="k-num" dir="ltr">- {{ orderMoney(order: $order, amount: $sums['itemDiscount']) }}</dd></div>
            @endif
            @if($sums['extraDiscount'] > 0)
                <div><dt>{{ translate('extra_discount') }}</dt><dd class="k-num" dir="ltr">- {{ orderMoney(order: $order, amount: $sums['extraDiscount']) }}</dd></div>
            @endif
            <div><dt>{{ translate('sub_total') }}</dt><dd class="k-num">{{ orderMoney(order: $order, amount: $sums['subTotal']) }}</dd></div>
            @if($sums['couponDiscount'] > 0)
                <div><dt>{{ translate('coupon_discount') }}</dt><dd class="k-num" dir="ltr">- {{ orderMoney(order: $order, amount: $sums['couponDiscount']) }}</dd></div>
            @endif
            @if($sums['referAndEarnDiscount'] > 0)
                <div><dt>{{ translate('referral_discount') }}</dt><dd class="k-num" dir="ltr">- {{ orderMoney(order: $order, amount: $sums['referAndEarnDiscount']) }}</dd></div>
            @endif
            <div><dt>{{ translate('tax') }}</dt><dd class="k-num">{{ orderMoney(order: $order, amount: $sums['taxTotal']) }}</dd></div>
            <div class="is-all"><dt>{{ translate('total') }}@if ($sums['tax_model'] == 'include') <small>({{ translate('Tax_:_Inc.') }})</small>@endif</dt><dd class="k-num">{{ orderMoney(order: $order, amount: $sums['totalAmount']) }}</dd></div>
            <div><dt>{{ translate('payment_Method') }}</dt><dd>{{ translate(str_replace('_', ' ', $order['payment_method'])) }}</dd></div>
        </dl>
    </article>
</div>

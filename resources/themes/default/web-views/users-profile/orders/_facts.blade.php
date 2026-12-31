{{-- What tells one order from another: its number, its day, how much is in it, whose it is, and what an edit of it left open. --}}
<h{{ $level ?? 3 }} class="lk-order__number"><a href="{{ route('account-order-details', ['id'=>$order->id]) }}">{{ translate('order') }} <bdi>#{{$order['id']}}</bdi></a></h{{ $level ?? 3 }}>
<p class="lk-order__facts">
    <time datetime="{{ $order['created_at'] }}">{{ dateForItsReaders(date: $order['created_at'], format: 'l j F') }}</time>
    <span>{{ \App\Services\Monitoring\InWords::counted('piece', (int) $order->order_details_sum_qty) }}</span>
    @if($order->seller_is == 'seller')
        <span class="lk-order__shop"><img alt="" width="22" height="22" loading="lazy" {{ sizedPicture(getStorageImages(path: $order?->seller?->shop->image_full_url, type: 'shop'), sizes: '22px') }}><bdi>{{ $order?->seller?->shop?->name }}</bdi></span>
    @elseif($order->seller_is == 'admin')
        <span class="lk-order__shop"><img alt="" width="22" height="22" loading="lazy" {{ sizedPicture(getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop'), sizes: '22px') }}><bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi></span>
    @endif
    @if(!empty($marketsToOffer))
        <span class="lk-order__market"><img alt="" width="18" height="18" loading="lazy" src="{{ \App\Services\Storefront\StorefrontChoice::flagOf(country: (string) $order->sold_in_market) }}">{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: (string) $order->sold_in_market) }}</span>
    @endif
</p>
@if($order->edited_status == 1)
    <p class="lk-order__edited">
        <span><x-lk.icon name="edit" />{{ translate('the_shop_changed_this_order') }}</span>
        @if($order?->latestEditHistory?->order_due_payment_status == 'unpaid' && $order?->latestEditHistory?->order_due_payment_method != "offline_payment" && $order?->latestEditHistory?->order_due_payment_method != "cash_on_delivery" && $order?->latestEditHistory?->order_due_amount > 0)
            <strong>{{ translate('still_to_pay') }} <bdi>{{ webCurrencyConverter(amount: $order->latestEditHistory->order_due_amount) }}</bdi></strong>
        @endif
        @if($order?->latestEditHistory?->order_return_payment_status == 'pending' && $order?->latestEditHistory?->order_return_amount > 0)
            <strong>{{ translate('comes_back_to_you') }} <bdi>{{ webCurrencyConverter(amount: $order->latestEditHistory->order_return_amount) }}</bdi></strong>
        @endif
    </p>
@endif

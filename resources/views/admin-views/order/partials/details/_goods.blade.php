{{-- What was bought, lying on a table. Expects $order, $linkedOrders, $totalDelivered. --}}
@php
    use Illuminate\Support\Str;

    $returns = [1 => ['warning', translate('refund_requested')], 2 => ['info', translate('refund_approved')], 3 => ['neutral', translate('refund_rejected')], 4 => ['danger', translate('refunded')]];
@endphp
<section class="k-pane k-order__goods" aria-labelledby="k-goods-title">
    <header class="k-pane__head">
        <h2 class="k-order__title" id="k-goods-title">{{ translate('products') }}</h2>
        @if ($linkedOrders->count() >0)
            <span class="k-note">{{ translate('linked_orders') }}:
                @foreach($linkedOrders as $linked)
                    <a class="k-num" href="{{ route('admin.orders.details', [$linked['id']]) }}">{{$linked['id'] }}</a>{{ $loop->last ? '' : (session('direction') === 'rtl' ? '،' : ',') }}
                @endforeach
            </span>
        @endif
    </header>
    <ol class="k-order__table">
        @foreach($order->details as $detail)
            @php($isProductUnavailable = $detail->productAllStatus === null)
            @php($productDetails = $detail?->productAllStatus ?? json_decode($detail->product_details, true))
            @if($productDetails)
                @php($address = route('admin.products.view', ['addedBy' => $productDetails['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $productDetails['id']]))
                <li @class(['is-gone' => $isProductUnavailable])>
                    <a class="k-order__photo" target="_blank" href="{{ $address }}" tabindex="-1" aria-hidden="true">
                        <img src="{{ getStorageImages(path:$detail?->productAllStatus?->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                    </a>
                    <div class="k-order__thing">
                        <a target="_blank" href="{{ $address }}" dir="auto">{{ $detail->productAllStatus?->nameForItsReader() ?? $productDetails['name'] }}</a>
                        <p>
                            @if ($detail->variant)<span dir="auto">{{$detail['variant']}}</span>@endif
                            <span>{{translate('unit_price')}}: <b class="k-num">{{ orderMoney(order: $order, amount: $detail['price']) }}</b></span>
                        </p>
                        @if ($isProductUnavailable)<small class="is-bad">{{ translate('This_product_has_been_deleted') }}</small>@endif
                        @isset ($returns[$detail['refund_request']])<x-k.badge :tone="$returns[$detail['refund_request']][0]">{{ $returns[$detail['refund_request']][1] }}</x-k.badge>@endisset
                        @if(isset($productDetails['digital_product_type']) && $productDetails['digital_product_type'] == 'ready_after_sell')
                            <button type="button" class="k-btn k-btn--{{ $detail->digital_file_after_sell || $order->seller_is != 'admin' ? 'secondary' : 'primary' }} k-btn--sm" data-bs-toggle="modal" data-bs-target="#fileUploadModal-{{ $detail->id }}">
                                <x-k.icon :name="$detail->digital_file_after_sell ? 'check' : 'file'" :size="15" /> {{ translate($detail->digital_file_after_sell ? 'the_file_is_with_the_customer' : 'upload_the_file_of_the_customer') }}
                            </button>
                        @endif
                    </div>
                    <span class="k-order__many k-num" aria-label="{{ translate('Qty') }} {{$detail['qty']}}">× {{$detail['qty']}}</span>
                    <div class="k-order__cost">
                        <b class="k-num">{{orderMoney(order: $order, amount: ($detail['price']*$detail['qty'])-$detail['discount'])}}</b>
                        @if ($detail['discount'] > 0)
                            <small><del class="k-num">{{ orderMoney(order: $order, amount: $detail['price']*$detail['qty']) }}</del></small>
                            <small>{{translate('discount')}}: <span class="k-num">{{orderMoney(order: $order, amount: $detail['discount'])}}</span></small>
                        @endif
                    </div>
                </li>
            @endif
        @endforeach
    </ol>
    <footer class="k-order__shop">
        @if($order->seller_is == 'admin')
            <a target="_blank" href="{{ route('admin.business-settings.inhouse-shop') }}" tabindex="-1" aria-hidden="true"><img src="{{ getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop') }}" alt="" width="44" height="44"></a>
            <div>
                <a target="_blank" href="{{ route('admin.business-settings.inhouse-shop') }}" dir="auto">{{ getInHouseShopConfig(key: 'name') }}</a>
                <p>{{translate('orders_Served')}}: <b class="k-num">{{ $totalDelivered }}</b></p>
            </div>
        @elseif(!empty($order->seller->shop))
            <a target="_blank" href="{{ route('admin.vendors.view', ['id' => $order->seller->id]) }}" tabindex="-1" aria-hidden="true"><img src="{{ getStorageImages(path:$order->seller->shop->image_full_url , type: 'backend-basic') }}" alt="" width="44" height="44"></a>
            <div>
                <a target="_blank" href="{{ route('admin.vendors.view', ['id' => $order->seller->id]) }}" dir="auto">{{ $order->seller->shop->name }}</a>
                <p><span>{{translate('orders_Served')}}: <b class="k-num">{{ $totalDelivered }}</b></span> <span dir="auto">{{ $order->seller->shop->address }}</span></p>
            </div>
            <a class="k-round" href="tel:{{ $order->seller->shop->contact }}" aria-label="{{ translate('Phone') }} {{ $order->seller->shop->contact }}" data-k-tip="{{ $order->seller->shop->contact }}"><x-k.icon name="phone" :size="18" /></a>
        @else
            <x-k.icon name="store" :size="22" /><p>{{ translate('no_shop_found') }}</p>
        @endif
    </footer>
</section>

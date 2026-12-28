{{-- The front of one shop: its name over the awning, its picture in the window, and a door with what is known of it. Expects $shopInfoArray and $seller_id. --}}
@php
    $__type = $shopInfoArray['id'] != 0 ? 'vendor' : 'inhouse';
    $__isOff = (bool) checkVendorAbility(type: $__type, status: 'temporary_close', vendor: $shopInfoArray);
    $__shut = $__isOff ? translate('Temporary_OFF') : (checkVendorAbility(type: $__type, status: 'vacation_status', vendor: $shopInfoArray) ? translate('closed_now') : null);
    $__name = $__type === 'vendor' ? $shopInfoArray['name'] : getInHouseShopConfig(key: 'name');
    $__mark = getStorageImages(path: $__type === 'vendor' ? $shopInfoArray['image_full_url'] : getInHouseShopConfig(key: 'image_full_url'), type: 'shop');
    $__banner = $__type === 'vendor' ? $shopInfoArray['banner_full_url'] : getInHouseShopConfig(key: 'banner_full_url');
    $__photo = is_array($__banner) && ($__banner['status'] ?? null) == 200 ? getStorageImages(path: $__banner, type: 'wide-banner') : null;
    $minimum_order_amount_status = getWebConfig(name: 'minimum_order_amount_status');
    $minimum_order_amount_by_seller = getWebConfig(name: 'minimum_order_amount_by_seller');
@endphp
<header @class(['lk-frontage', 'is-shut' => $__shut])>
    <div class="lk-frontage__fascia" data-lk-scheme="dark">
        <span class="lk-frontage__mark"><img src="{{ $__mark }}" alt="" width="120" height="120"></span>
        <h1><bdi>{{ $__name }}</bdi></h1>
    </div>
    <span class="lk-front__awning" aria-hidden="true"></span>
    <div class="lk-frontage__window">
        @if ($__photo)<img src="{{ $__photo }}" alt="" width="1200" height="400" fetchpriority="high">
        @else<span class="lk-front__bare"><x-lk.scene name="gift" :height="150" early /><x-lk.scene name="shelf" :height="230" early /><x-lk.scene name="bag_full" :height="150" early /></span>@endif
        @if ($__shut)<span class="lk-front__shut">{{ $__shut }}</span>@endif
    </div>
    <div class="lk-frontage__door">
        <dl>
            <div>
                <dt>{{ translate('rating') }}</dt>
                <dd>@if ($shopInfoArray['total_review'] > 0)<x-lk.stars :value="round($shopInfoArray['average_rating'], 1)" :count="$shopInfoArray['total_review']" />@else{{ translate('new_shop_without_reviews_yet') }}@endif</dd>
            </div>
            <div><dt>{{ translate('orders') }}</dt><dd><bdi>{{ number_format($shopInfoArray['total_order']) }}</bdi></dd></div>
            @if ($minimum_order_amount_status == 1 && $minimum_order_amount_by_seller == 1 && $shopInfoArray['minimum_order_amount'] > 0)
                <div><dt>{{ translate('minimum_order_amount') }}</dt><dd><bdi>{{ webCurrencyConverter(amount: $shopInfoArray['minimum_order_amount']) }}</bdi></dd></div>
            @endif
        </dl>
        @if (auth('customer')->check())
            <x-lk.button kind="main" icon="message" data-lk-open="lk-shop-message" :disabled="$__isOff">{{ translate('chat') }}</x-lk.button>
        @else
            <x-lk.button kind="main" icon="message" :href="route('customer.auth.login')">{{ translate('chat') }}</x-lk.button>
        @endif
    </div>
</header>

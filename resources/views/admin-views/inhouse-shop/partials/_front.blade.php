{{-- The shop as it stands in the street: its name on the board, its cover in the window, and the sign in the door that says whether it sells. $state: open | closed | holiday. While it is edited it follows the form beside it. --}}
@php
    $hasCover = !empty(getInHouseShopConfig(key: 'banner_full_url')['path'] ?? null);
    $cover = getStorageImages(path: getInHouseShopConfig(key: 'banner_full_url'), type: 'backend-banner', source: dynamicAsset('public/assets/new/back-end/img/inhouse-banner.webp'));
    $logo = getInHouseShopConfig(key: 'image') === 'def.png' ? dynamicAsset(path: 'public/assets/back-end/img/placeholder/shop.png') : getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop');
@endphp
<div class="k-front" data-is="{{ $state }}">
    <div class="k-front__board">
        <img class="k-front__logo" src="{{ $logo }}" alt="" width="76" height="76" @if ($editing) data-k-mirror-picture="image" @endif>
        <div>
            <b dir="auto" @if ($editing) data-k-mirror="name" @endif>{{ getInHouseShopConfig(key: 'name') }}</b>
            <span dir="auto" @if ($editing) data-k-mirror="address" @endif>{{ getInHouseShopConfig(key: 'address') }}</span>
        </div>
    </div>
    <i class="k-front__awning" aria-hidden="true"></i>
    <div class="k-front__house">
        <div class="k-front__window">
            @unless ($hasCover)<div class="k-front__shelf" aria-hidden="true"><x-k.scene name="gift" :height="150" /><x-k.scene name="shelf" :height="210" /><x-k.scene name="bottle_full" :height="150" /></div>@endunless
            <img src="{{ $hasCover ? $cover : '' }}" @if (!$hasCover) hidden @endif alt="" width="1600" height="600" @if ($editing) data-k-mirror-picture="shop_banner" @endif>
        </div>
        <div class="k-front__door" aria-hidden="true">
            <span class="k-front__sign"><b>{{ ['open' => translate('open_for_customers'), 'closed' => translate('closed_now'), 'holiday' => translate('on_holiday')][$state] }}</b></span>
            <i class="k-front__handle"></i>
        </div>
        <i class="k-front__shutter" aria-hidden="true"></i>
    </div>
</div>

{{-- What the merchant promises, and the shop the product comes from. --}}
<div class="lk-item__shop">
    @php($companyReliability = getWebConfig('company_reliability'))
    @if ($companyReliability != null)
        <ul class="lk-vows product-details-shipping-details">
            @foreach ($companyReliability as $value)
                @if ($value['status'] == 1 && !empty($value['title']))
                    <li>
                        @if (!empty($value['image']))
                            <img {{ sizedPicture(getStorageImages(path: imagePathProcessing(imageData: $value['image'], path: 'company-reliability'), type: 'source', source: 'public/assets/front-end/img' . '/' . $value['item'] . '.png'), sizes: '30px') }} alt="" width="30" height="30" loading="lazy">
                        @else
                            <x-lk.icon :name="['delivery_info' => 'truck', 'safe_payment' => 'lock', 'return_policy' => 'undo', 'authentic_product' => 'shield-check'][$value['item']] ?? 'check-circle'" size="28" />
                        @endif
                        <span>{{ translate($value['title']) }}</span>
                    </li>
                @endif
            @endforeach
        </ul>
    @endif

    @if (getWebConfig(name: 'business_mode')=='multi')
        @if ($product->added_by == 'seller')
            @if (isset($product->seller->shop))
                <div class="lk-from">
                    <a class="lk-from__shop" href="{{ route('vendor-shop', ['slug' => $product?->seller?->shop->slug]) }}">
                        <img {{ sizedPicture(getStorageImages(path: $product?->seller?->shop->image_full_url, type: 'shop'), sizes: '64px') }} alt="" width="64" height="64" loading="lazy">
                        <span>
                            <small>{{ translate('sold_by') }}</small>
                            <b dir="auto">{{ $product->seller->shop->name }}</b>
                            @if (checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product->seller->shop))
                                <em>{{ translate('Temporary_OFF') }}</em>
                            @elseif (checkVendorAbility(type: 'vendor', status: 'vacation_status', vendor: $product->seller->shop))
                                <em>{{ translate('closed_Now') }}</em>
                            @endif
                        </span>
                    </a>
                    @include('web-views.products.partials._seller-stats-chat', [
                        'chatDisabled' => checkVendorAbility(type: 'vendor', status: 'temporary_close', vendor: $product->seller->shop),
                    ])
                </div>
            @endif
        @else
            <div class="lk-from">
                <a class="lk-from__shop get-view-by-onclick" data-link="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}" href="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}">
                    <img {{ sizedPicture(getStorageImages(path: getInHouseShopConfig(key: 'image_full_url'), type: 'shop'), sizes: '64px') }} alt="" width="64" height="64" loading="lazy">
                    <span>
                        <small>{{ translate('sold_by') }}</small>
                        <b dir="auto">{{ getInHouseShopConfig(key: 'name') }}</b>
                        @if (checkVendorAbility(type: 'inhouse', status: 'temporary_close'))
                            <em>{{ translate('Temporary_OFF') }}</em>
                        @elseif (checkVendorAbility(type: 'inhouse', status: 'vacation_status'))
                            <em>{{ translate('closed_Now') }}</em>
                        @endif
                    </span>
                </a>
                @include('web-views.products.partials._seller-stats-chat', [
                    'chatDisabled' => checkVendorAbility(type: 'inhouse', status: 'temporary_close'),
                ])
            </div>
        @endif
    @endif
</div>

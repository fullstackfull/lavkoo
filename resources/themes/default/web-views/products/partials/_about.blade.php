{{-- Who made it, what it is called and what others said of it. `at` is empty on the product's own page, where the name is the title and not a way there. --}}
@php
    $isPage = $at === '';
    $brand = getWebConfig(name: 'product_brand') ? $product->brand : null;
    $brandPage = $brand ? (\Illuminate\Support\Facades\Route::has('brand-products') && $brand->slug ? route('brand-products', ['slug' => $brand->slug]) : route('products', ['brand_id' => $brand->id])) : null;
@endphp
<header class="lk-item__about">
    @if ($brand)
        <a class="lk-item__brand" href="{{ $brandPage }}">
            @if ($isPage && $brand->image)<img {{ sizedPicture(getStorageImages(path: $brand->image_full_url, type: 'brand'), sizes: '34px') }} alt="" width="34" height="34">@endif
            <bdi>{{ $brand->name }}</bdi>
        </a>
    @endif
    @if ($isPage)
        <h1 @class(['lk-item__name', 'is-long' => mb_strlen((string) $product->name) > 60]) dir="auto">{{ $product->name }}</h1>
    @else
        <a class="lk-item__name" dir="auto" href="{{ route('product', $product->slug) }}">{{ $product->name }}</a>
    @endif
    @if (!$isPage)
        @if (getWebConfig(name: 'business_mode') == 'multi')
            @if ($product->added_by == 'admin')
                <a class="lk-item__from" href="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}"><x-lk.icon name="store" size="18" /><bdi>{{ getInHouseShopConfig('name') ?? '' }}</bdi></a>
            @else
                <a class="lk-item__from" href="{{ route('vendor-shop', ['slug' => $product->seller?->shop?->slug]) }}"><x-lk.icon name="store" size="18" /><bdi>{{ $product->seller?->shop?->name ?? '' }}</bdi></a>
            @endif
        @endif
    @endif
    <div class="lk-item__heard">
        @if ($overallRating[0] != 0)
            @if ($isPage)
                <a href="#reviews"><x-lk.stars :value="$overallRating[0]" :count="$overallRating[1]" /><span class="lk-unseen">{{ translate('reviews') }}</span></a>
            @else
                <x-lk.stars :value="$overallRating[0]" :count="$overallRating[1]" />
            @endif
        @endif
        @if ($countOrder > 0)<span>{{ countOf(of: 'order', count: $countOrder) }}</span>@endif
        <span data-lk-counted @if ($countWishlist < 1) hidden @endif><x-lk.icon name="heart" size="16" /><span class="lk-unseen">{{ translate('wish_listed') }}</span> <bdi class="countWishlist-{{ $product->id }}">{{ $countWishlist }}</bdi></span>
    </div>

    @if ($product['product_type'] == 'digital')
        @if (count($productPublishingHouseInfo['data']) > 0)
            <p class="lk-item__hands">{{ translate('Publishing_House') }}:
                @foreach ($productPublishingHouseInfo['data'] as $publishingHouseName)
                    <a href="{{ route('products', ['publishing_house_id' => $publishingHouseName['id'], 'product_type' => 'digital', 'page' => 1]) }}"><bdi>{{ $publishingHouseName['name'] }}</bdi></a>
                @endforeach
            </p>
        @endif
        @if (count($productAuthorsInfo['data']) > 0)
            <p class="lk-item__hands">{{ translate('Author') }}:
                @foreach ($productAuthorsInfo['data'] as $productAuthor)
                    <a href="{{ route('products', ['author_id' => $productAuthor['id'], 'product_type' => 'digital', 'page' => 1]) }}"><bdi>{{ $productAuthor['name'] }}</bdi></a>
                @endforeach
            </p>
        @endif
    @endif
</header>

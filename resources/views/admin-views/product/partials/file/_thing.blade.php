{{-- The product itself: its photographs in the niche and on the shelf, its name in every language, what it costs, and how it sells. --}}
@php
    use App\Services\Catalog\ProductShelf;
    use App\Services\Storefront\StorefrontChoice;

    $isOfAShop = $product->added_by == 'seller';
    $before = productMoney(product: $product, amount: $product->unit_price);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $limit = ProductShelf::limitOf(product: $product);
    $left = (int) $product->current_stock;
    $stands = match (true) { $left <= 0 => 'gone', $left <= $limit => 'low', default => 'full' };
    $shop = $isOfAShop ? $product->seller?->shop : null;
@endphp
<section class="k-file" data-k-niche>
    <div class="k-file__still">
        <div class="k-file__niche">
            @foreach ($photographs as $place => $photograph)
                <a href="{{ $photograph }}" data-lightbox="products-details-image" data-k-photograph="{{ $place }}" @if ($place > 0) hidden @endif title="{{ translate('view') }}"><img src="{{ $photograph }}" alt="{{ $place === 0 ? $product['name'] : '' }}" width="600" height="760" @if ($place > 0) loading="lazy" @endif></a>
            @endforeach
        </div>
        <div class="k-file__shelf">
            @if (count($photographs) > 1)
                <div class="k-file__small">
                    @foreach ($photographs as $place => $photograph)
                        <button type="button" data-k-show="{{ $place }}" aria-pressed="{{ $place === 0 ? 'true' : 'false' }}" aria-label="{{ translate('image') }} {{ $place + 1 }}"><img src="{{ $photograph }}" alt="" width="52" height="64" loading="lazy"></button>
                    @endforeach
                </div>
            @endif
            <button type="button" class="k-round" data-bs-toggle="offcanvas" data-bs-target="#offcanvasEditImages" title="{{ translate('Edit_Images') }}" aria-label="{{ translate('Edit_Images') }}"><x-k.icon name="camera" :size="18" /></button>
        </div>
    </div>

    <div class="k-file__told">
        <p class="k-file__from">
            @if ($shop)
                <a href="{{ route('vendor-shop', ['slug' => $shop->slug]) }}" target="_blank" title="{{ translate('Visit_Shop') }}"><bdi>{{ $shop->name }}</bdi></a>
            @elseif (!$isOfAShop)
                <a href="{{ route('vendor-shop', ['slug' => getInHouseShopConfig(key: 'slug')]) }}" target="_blank" title="{{ translate('Visit_Shop') }}"><bdi>{{ getInHouseShopConfig(key: 'name') }}</bdi></a>
            @endif
            <span>{{ translate('products') }}: <span class="k-num">{{ number_format($shopHas) }}</span></span>
            @if ($productActive && $isActive)
                <a class="k-file__out" href="{{ route('product', $product['slug']) }}" target="_blank"><x-k.icon name="globe" :size="16" /> {{ translate('View in Website') }}</a>
            @endif
        </p>

        <div class="tab-content">
            @foreach ($languages as $language)
                <div class="tab-pane fade {{ $language == $openLanguage ? 'show active' : '' }} language-wise-details" id="{{ $language }}-page-form" aria-labelledby="{{ $language }}-link">
                    <h2 class="k-file__name" dir="auto">{{ $nameIn($language) }}</h2>
                    @if (trim(strip_tags($toldIn($language))) !== '')
                        <p class="k-file__words" dir="auto">{{ Str::limit(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $toldIn($language)))))), 260) }}</p>
                    @else
                        <p class="k-file__words is-none">{{ translate('nothing_is_told_of_it_yet') }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="k-file__tongues">
            <x-k.languages>
                @foreach ($languages as $language)
                    <a class="nav-link action-for-lang-tab {{ $language == $openLanguage ? 'active' : '' }}" href="javascript:" data-bs-toggle="pill" role="tab"
                       data-target-tab="#{{ $language }}-page-form" data-target-group=".language-wise-details" id="{{ $language }}-link">{{ languageNameForItsReaders(code: $language, name: ucfirst(getLanguageName($language))) }}</a>
                @endforeach
            </x-k.languages>
            <button type="button" class="k-btn k-btn--ghost k-btn--sm" data-bs-toggle="offcanvas" data-bs-target="#offcanvasProductDetails">{{ translate('See_More') }}</button>
        </div>

        <div class="k-file__price">
            <strong class="k-num">{{ $reduced }}</strong>
            @if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif
            @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
                <x-k.badge tone="accent" :dot="false">{{ translate($product->clearanceSale ? 'Clearance_Sale' : 'discount') }} <span class="k-num">{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</span></x-k.badge>
            @endif
            @if (StorefrontChoice::isTold(country: $product['storefront_country']))<span class="k-land"><x-k.flag :market="$product['storefront_country']" size="22" /> {{ StorefrontChoice::nameOf(country: $product['storefront_country']) }}</span>@endif
        </div>

        <dl class="k-file__runs">
            <div>
                <dt>{{ translate('Total_Qty_Sold') }}</dt>
                <dd class="k-num">{{ number_format($product['total_qty_sold']) }}</dd>
            </div>
            <div>
                <dt>{{ translate('Total_Order_Amount') }}</dt>
                <dd class="k-num">{{ productMoney(product: $product, amount: $product['priceSum'] - $product['discountSum']) }}</dd>
            </div>
            @if ($product->product_type == 'physical')
                <div class="is-{{ $stands }}">
                    <dt>{{ translate('current_Stock') }}</dt>
                    <dd><span class="k-num">{{ number_format($left) }}</span> <i data-k-bottle="drop" data-k-level="{{ $stands === 'low' ? round(.08 + .22 * $left / $limit, 2) : min(1, round(.3 + .7 * ($left - $limit) / ($limit * 4), 2)) }}" data-k-state="{{ $stands }}" aria-hidden="true"></i></dd>
                    @if ($stands !== 'full')<dd class="k-file__state">{{ translate($stands === 'gone' ? 'Out_of_Stock' : 'Low_Stock') }}</dd>@endif
                </div>
            @endif
            <div class="k-file__days">
                <dt>{{ translate('last_30_days') }}: <span class="k-num">{{ number_format($recently) }}</span></dt>
                <dd>@if ($recently > 0)<div data-k-spark="{{ json_encode($days) }}" data-k-kind="bars"></div>@else<span class="k-file__none">{{ translate('nothing_sold_in_these_days') }}</span>@endif</dd>
            </div>
        </dl>
    </div>
</section>

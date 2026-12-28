{{-- A product read beside its list. Expects what App\Services\Catalog\ProductAtAGlance::of() answers. --}}
@php
    use App\Services\Storefront\StorefrontChoice;

    $isOfAShop = $product->added_by === 'seller';
    $isPhysical = $product->product_type === 'physical';
    $before = productMoney(product: $product, amount: $product->unit_price);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $limit = $isOfAShop && (int) $product->seller?->stock_limit >= 1 ? (int) $product->seller->stock_limit : max(1, (int) getWebConfig(name: 'stock_limit'));
    $stockState = match (true) {
        $product->current_stock <= 0 => ['danger', 'Out_of_Stock'],
        $product->current_stock <= $limit => ['warning', 'Low_Stock'],
        default => ['success', 'in_stock'],
    };
    $state = match (true) {
        $isOfAShop && $product->request_status == 0 => ['info', 'pending'],
        $isOfAShop && $product->request_status == 2 => ['danger', 'denied'],
        default => $product->status == 1 ? ['success', 'active'] : ['neutral', 'inactive'],
    };
    $rating = $product->rating->first()?->average;
@endphp
<div class="k-glance">
    <header class="k-glance__lead k-glance__lead--pictured">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="168" height="168" data-k-lands>
        <div>
            <p class="k-glance__when">{{ $product->translations->firstWhere('key', 'name')?->value ?? $product->name }}</p>
            <strong class="k-glance__figure k-num">{{ $reduced }}</strong>
            @if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif
            <div class="k-glance__tags">
                <x-k.badge :tone="$state[0]">{{ translate($state[1]) }}</x-k.badge>
                @if ($product['storefront_country'])
                    <x-k.badge :dot="false">{{ StorefrontChoice::nameOf(country: $product['storefront_country']) }}</x-k.badge>
                @endif
                @if ($product->clearanceSale)
                    <x-k.badge tone="accent" :dot="false">{{ translate('Clearance_Sale') }}</x-k.badge>
                @endif
            </div>
        </div>
    </header>

    <div class="k-glance__counts">
        @if ($isPhysical)
            <div>
                <span>{{ translate('current_stock') }}</span>
                <strong class="k-num">{{ (int) $product->current_stock }}</strong>
                <x-k.badge :tone="$stockState[0]">{{ translate($stockState[1]) }}</x-k.badge>
            </div>
        @endif
        <div data-k-units="{{ json_encode($days) }}">
            <span>{{ translate('last_30_days') }}</span>
            <strong class="k-num">{{ $recently }}</strong>
        </div>
        <div>
            <span>{{ translate('total_sold') }}</span>
            <strong class="k-num">{{ $sold }}</strong>
        </div>
        @if ($rating)
            <div>
                <span>{{ translate('rating') }}</span>
                <strong class="k-num">{{ round((float) $rating, 1) }}</strong>
            </div>
        @endif
    </div>

    @if ($variants)
        <section class="k-glance__part">
            <h3 class="k-glance__title">{{ translate('variants') }} <span class="k-num">{{ count($variants) }}</span></h3>
            <ul class="k-glance__lines k-glance__lines--plain">
                @foreach ($variants as $variant)
                    <li>
                        <span class="k-glance__name">{{ $variant['name'] }}</span>
                        @if ($variant['stock'] !== null)
                            <span class="k-glance__many k-num {{ $variant['stock'] <= 0 ? 'is-out' : '' }}">{{ $variant['stock'] }}</span>
                        @endif
                        <span class="k-num">{{ $variant['written'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <dl class="k-glance__facts">
        @foreach (array_filter([
            'category' => $product->category?->default_name,
            'brand' => $product->brand?->default_name,
            'store' => $isOfAShop ? $product->seller?->shop?->name : getInHouseShopConfig(key: 'name'),
            'sku' => $product->code,
        ]) as $label => $value)
            <div>
                <dt>{{ translate($label) }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="k-glance__papers">
        <a class="k-btn k-btn--primary" href="{{ route('admin.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /> {{ translate('edit') }}</a>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /> {{ translate('barcode') }}</a>
    </div>
</div>

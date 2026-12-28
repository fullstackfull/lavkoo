{{-- The hall of those who stand first since the shop opened: a niche for each of the eight lists with the one who leads it, and under the row the list of the niche that is chosen. The choice is
     eight radio buttons, so it needs no script and answers to the arrow keys. --}}
@php
    use Illuminate\Support\Str;

    $goods = fn ($products, string $of, ?string $title, Closure $value): array => [
        'shape' => 'goods', 'title' => $title, 'of' => translate($of),
        'first' => ($first = $products?->first()) ? [
            'image' => getStorageImages(path: $first->thumbnail_full_url, type: 'backend-product'),
            'name' => $first->translations->firstWhere('key', 'name')?->value ?? $first['name'],
            ...$value($first),
        ] : null,
    ];
    $counted = fn (string $of, int|float|string|null $count): array => ['value' => number_format((int) $count), 'unit' => countedWord(of: $of, count: (int) $count)];
    $rated = fn ($product): array => $counted('review', $product['reviews_count']);
    $sold = fn ($product): array => $counted('piece', $product->total_qty_sold);
    $person = fn (?object $one, array $value): ?array => $one ? ['image' => getStorageImages(path: $one->image_full_url, type: 'backend-profile'), 'name' => trim($one['f_name'] . ' ' . $one['l_name']), ...$value] : null;
    $shop = fn (?object $shop, array $value): ?array => $shop ? ['image' => getStorageImages(path: $shop->image_full_url, type: 'backend-basic'), 'name' => $shop->name, ...$value] : null;
    $customer = $data['top_customer']?->first();
    $rider = $data['topRatedDeliveryMan']?->first();
    $seller = $data['topVendorByEarning']?->first(fn ($wallet) => isset($wallet->seller->shop));
    $loved = $data['topVendorListByWishlist']?->first(fn ($vendor) => isset($vendor?->shop));

    $niches = [
        'own-sold' => $goods($data['topSellProduct'], 'Inhouse_Products', translate('Top_Selling_Products'), $sold),
        'own-rated' => $goods($data['mostRatedProducts'], 'Inhouse_Products', translate('Most_Rated_Products'), $rated),
        'shops-sold' => $goods($data['vendorTopSellProduct'], 'Vendor_Products', translate('Top_Selling_Products'), $sold),
        'shops-rated' => $goods($data['vendorMostRatedProducts'], 'Vendor_Products', translate('Most_Rated_Products'), $rated),
        'stores-sold' => ['shape' => 'shop', 'title' => translate('top_selling_stores'), 'of' => null, 'first' => $shop($seller?->seller->shop, $counted('order', $seller?->orders_count))],
        'stores-loved' => ['shape' => 'shop', 'title' => translate('Most_Popular_Stores'), 'of' => null, 'first' => $shop($loved?->shop, ['value' => number_format($loved?->wishlist_count ?? 0), 'sign' => 'heart', 'unit' => translate('wishlist')])],
        'customers' => ['shape' => 'person', 'title' => translate('top_customers'), 'of' => null, 'first' => $person($customer, $counted('order', $customer?->orders_count))],
        'riders' => ['shape' => 'person', 'title' => translate('Top_Delivery_Man'), 'of' => null, 'first' => $person($rider, ['value' => round($rider?->review_avg_rating ?? 0, 2), 'sign' => 'star', 'unit' => translate('out_of_five')])],
    ];
@endphp
<section class="k-pane k-firsts" aria-labelledby="k-firsts-title">
    <header class="k-pane__head">
        <h2 class="k-title" id="k-firsts-title">{{ translate('the_firsts_of_the_shop') }}</h2>
        <span class="k-note">{{ translate('since_the_start') }}</span>
    </header>
    <fieldset class="k-firsts__hall">
        <legend>{{ translate('the_firsts_of_the_shop') }}</legend>
        @foreach ($niches as $key => $niche)
            <label class="k-first k-first--{{ $niche['shape'] }}">
                <input type="radio" name="k_first" value="{{ $key }}" @checked($loop->first)>
                <span class="k-first__of">{{ $niche['title'] }}@if ($niche['of'])<small>{{ $niche['of'] }}</small>@endif</span>
                <span class="k-first__niche">
                    @if ($niche['first'])<img src="{{ $niche['first']['image'] }}" alt="" width="120" height="150" loading="lazy">@endif
                </span>
                <span class="k-first__said">
                    @if ($niche['first'])
                        <b class="k-num">{{ $niche['first']['value'] }}</b>
                        @isset($niche['first']['sign'])<x-k.icon :name="$niche['first']['sign']" :size="16" class="k-first__sign" /><span class="visually-hidden">{{ $niche['first']['unit'] }}</span>@else<small>{{ $niche['first']['unit'] }}</small>@endisset
                    @else
                        <small>{{ translate('nobody_yet') }}</small>
                    @endif
                </span>
                <span class="k-first__name">{{ $niche['first']['name'] ?? '' }}</span>
            </label>
        @endforeach
    </fieldset>
    <div class="k-firsts__lists">
        @include('admin-views.system.partials._products', ['mostRatedProducts' => $data['mostRatedProducts'], 'topSellProduct' => $data['topSellProduct']])
        @include('admin-views.system.partials._vendor-products', ['vendorMostRatedProducts' => $data['vendorMostRatedProducts'], 'vendorTopSellProduct' => $data['vendorTopSellProduct']])
        @include('admin-views.system.partials._stores', ['topVendorListByWishlist' => $data['topVendorListByWishlist'], 'topVendorByEarning' => $data['topVendorByEarning'], 'topVendorMoney' => $data['topVendorMoney']])
        @include('admin-views.system.partials._users', ['top_customer' => $data['top_customer'], 'topRatedDeliveryMan' => $data['topRatedDeliveryMan']])
    </div>
</section>

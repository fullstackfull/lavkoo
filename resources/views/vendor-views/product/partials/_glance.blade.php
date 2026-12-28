{{-- One of the shop's own products, read beside its list. Expects what App\Services\Catalog\ProductAtAGlance::of() answers, and `whyItCameBack`. --}}
@php
    use App\Services\Catalog\ProductShelf;
    use App\Services\Catalog\ShopWindow;

    $before = productMoney(product: $product, amount: $product->unit_price);
    $reduced = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
    $state = ShopWindow::stateOf(product: $product);
    $left = (int) $product->current_stock;
    $limit = ProductShelf::limitOf(product: $product);
    $stands = match (true) { $left <= 0 => 'gone', $left <= $limit => 'low', default => 'full' };
    [$tone, $word] = match ($state) {
        ShopWindow::WAITING => ['info', translate('waits_for_the_platform')],
        ShopWindow::SENT_BACK => ['danger', translate('sent_back_to_you')],
        ShopWindow::HIDDEN => ['neutral', translate('taken_out_by_you')],
        ShopWindow::SOLD_OUT => ['danger', translate('Out_of_Stock')],
        default => ['success', translate('offered_for_sale')],
    };
    $rating = $product->rating->first()?->average;
@endphp
<div class="k-glance">
    <header class="k-glance__lead k-glance__lead--pictured">
        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="168" height="168" data-k-lands>
        <div>
            <p class="k-glance__when">{{ $product->name }}</p>
            <strong class="k-glance__figure k-num">{{ $reduced }}</strong>
            @if ($reduced !== $before)<del class="k-num">{{ $before }}</del>@endif
            <div class="k-glance__tags">
                <x-k.badge :tone="$tone">{{ $word }}</x-k.badge>
                @if ($product->clearanceSale)
                    <x-k.badge tone="accent" :dot="false">{{ translate('Clearance_Sale') }}</x-k.badge>
                @endif
            </div>
        </div>
    </header>

    @if ($whyItCameBack)
        @include('vendor-views.product.partials._why-it-came-back', ['said' => $whyItCameBack])
    @endif

    <div class="k-glance__counts">
        @if ($product->product_type === 'physical')
            <div>
                <span>{{ translate('current_stock') }}</span>
                <span class="k-left is-{{ $stands }}">
                    <i data-k-bottle="drop" data-k-level="{{ $stands === 'low' ? round(.08 + .22 * $left / $limit, 2) : min(1, round(.3 + .7 * ($left - $limit) / ($limit * 4), 2)) }}" data-k-state="{{ $stands }}" aria-hidden="true"></i>
                    <strong class="k-num">{{ $left }}</strong>
                </span>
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
            translate('category') => $product->category?->default_name,
            translate('brand') => $product->brand?->default_name,
            translate('sku') => $product->code,
        ]) as $label => $value)
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="k-glance__papers">
        <a class="k-btn k-btn--primary" href="{{ route('vendor.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /> {{ $state === ShopWindow::SENT_BACK ? translate('put_it_right') : translate('edit') }}</a>
        @if ($state !== ShopWindow::WAITING)
            <a class="k-btn k-btn--secondary" href="{{ route('vendor.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /> {{ translate('barcode') }}</a>
        @endif
    </div>
</div>

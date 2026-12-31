{{-- The sheet over the edge of the stage: what it is, what it costs, which one, how many, and what one asks before buying. --}}
@php
    $__signals = app(\App\Services\Storefront\ProductPageSignalsService::class);
    $__off = $__signals->discountPercentage($product);
    $__offEnds = $__off > 0 && $__signals->discountHasALastDay($product);
    $__authenticity = $__signals->authenticityBadge();
    $__viewers = $__signals->liveViewers($product);
    $__shortDescription = $__signals->shortDescription($product);
    $__hasMore = $__signals->hasMoreToRead($product);
    $__abilityOf = $product->added_by == 'seller' ? ['type' => 'vendor', 'vendor' => $product->seller->shop] : ['type' => 'inhouse'];
    $__isShut = checkVendorAbility(...$__abilityOf, status: 'temporary_close') || checkVendorAbility(...$__abilityOf, status: 'vacation_status');
@endphp
@include('web-views.products.partials._about', ['at' => ''])

<form class="addToCartDynamicForm add-to-cart-details-form lk-buy">
    @csrf
    <input type="hidden" name="id" value="{{ $product->id }}">
    @include('web-views.products.partials._cost')
    @if ($__viewers)
        <p class="lk-buy__seen"><x-lk.icon name="eye" size="18" />{{ translate('looking_at_this_product_now') }}: <b>{{ countOf(of: 'person', count: $__viewers) }}</b></p>
    @endif
    @if ($__shortDescription)
        <p class="lk-buy__short" dir="auto">{{ $__shortDescription }} @if ($__hasMore)<a href="#overview">{{ translate('read_more') }}</a>@endif</p>
    @endif

    @include('web-views.products.partials._kinds', ['at' => '', 'listsShades' => $__listsShades, 'pricesOptions' => $__pricesOptions])
    <script type="application/json" data-lk-told>@json($__choices->toTell(product: $product))</script>

    <div class="lk-buy__many">
        @include('web-views.products.partials._quantity')
        <p class="product-details-chosen-price-section"><span>{{ translate('total_price') }}</span> <x-lk.price written="product-details-chosen-price-amount" :now="webCurrencyConverter(amount: $initialProductConfig['total_quantity_price'])" /></p>
    </div>
    <div class="product-add-and-buy-section-parent">
        @include('web-views.products.partials._take', ['form' => '.add-to-cart-details-form', 'isShut' => $__isShut])
        @include('web-views.products.partials._shut-shop')
    </div>
</form>

@include('web-views.products.partials._facts')
@if (app(\App\Services\Storefront\ComparedProducts::class)->isOn() && empty($smallShop))
    <form action="{{ route('product-compare.index') }}" method="post" class="lk-buy__beside">
        @csrf
        <input type="hidden" name="product_id" value="{{ $product->id }}">
        <x-lk.button kind="text" icon="layers" type="submit">{{ translate('put_it_beside_another_product') }}</x-lk.button>
    </form>
@endif

<x-lk.price class="lk-buy__price" size="large" written="discounted-unit-price" :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')">
    @if (getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0)
        <del class="lk-price__before product-total-unit-price">{{ webCurrencyConverter(amount: $product->unit_price) }}</del>
        <span class="lk-price__saving">{{ translate('you_save') }} <bdi dir="ltr">{{ getProductPriceByType(product: $product, type: 'discount', result: 'string') }}</bdi></span>
    @endif
</x-lk.price>
@include('web-views.partials.pay-plans._under', ['place' => 'product', 'ask' => route('pay-plans.product', ['product' => $product->id])])
@php($__wholesale = app(\App\Services\Wholesale\WholesalePrices::class)->stepsToShow(product: $product))
@if ($__wholesale)
    <x-lk.area name="wholesale" here />
    <div class="lk-by-many" role="group" aria-label="{{ translate('your_wholesale_price') }}">
        <b><x-lk.icon name="layers" size="18" />{{ translate('your_wholesale_price') }}</b>
        @foreach ($__wholesale as $__kind)
            @if ($__kind['variant'] !== '')<small><bdi>{{ $__kind['variant'] }}</bdi></small>@endif
            <ul>
                @foreach ($__kind['steps'] as $__step)
                    <li><span>{{ translate('from') }} {{ countOf(of: 'piece', count: $__step['from']) }}</span><x-lk.price :now="webCurrencyConverter(amount: $__step['price'])" size="small" /></li>
                @endforeach
            </ul>
        @endforeach
    </div>
@endif

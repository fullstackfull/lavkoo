{{-- Today's deal on its lit card with the clock to midnight, or a product the shop recommends where no deal runs; then what came in last. --}}
@if (isset($dealOfTheDay->product) || isset($recommendedProduct->discount_type))
    @php($__today = $dealOfTheDay->product ?? $recommendedProduct)
    <section class="tbs is-home">
        <div class="container">
            <div class="ml-dotd ml-dotd--split ml-reveal">
                <div class="ml-dotd__copy">
                    <span class="ml-eyebrow">{{ isset($dealOfTheDay->product) ? translate('deal_of_the_day') : translate('recommended_product') }}</span>
                    <h2>{{ $__today->name }}</h2>
                    @if (isset($dealOfTheDay->product))
                        @include('theme-sections.partials.clock', ['end' => now()->endOfDay()->getTimestamp(), 'withDays' => false])
                    @endif
                    <a class="ml-btn" href="{{ route('product', $__today->slug) }}">{{ translate('Grab_This_Deal') }}</a>
                </div>
                <div class="ml-dotd__card">
                    @include('theme-sections.partials.product-card', ['product' => $__today, 'addToCart' => true, 'wishlisted' => $__wishlisted])
                </div>
            </div>
        </div>
    </section>
@endif
@if (count($latestProductsList) > 0)
    @include('web-views.partials._home-shelf', ['id' => 'latest', 'title' => translate('latest_products'), 'way' => route('latest-products'), 'products' => $latestProductsList->take(8), 'rail' => false])
@endif

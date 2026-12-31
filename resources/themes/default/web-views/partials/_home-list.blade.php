{{-- Six products one under the other, where the name and the price beside it decide: what sells best, and what is rated best. --}}
<div class="lk-home-list">
    @include('theme-sections.partials.heading', ['s' => [], 'head' => ['title' => $title, 'way' => $way]])
    <ol class="ml-plist">
        @foreach ($products as $product)
            <li class="ml-reveal">
                <a class="ml-plist__row" href="{{ route('product', $product->slug) }}">
                    <img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '84px') }} alt="" width="84" height="96" loading="lazy" decoding="async">
                    <span class="ml-plist__body">
                        <b>{{ $product->name }}</b>
                        @if (getOverallRating($product->reviews)[0] > 0)
                            <span class="ml-stars"><span class="sr-only">{{ translate('rating') }}:</span><x-lk.icon name="star" size="14" /> {{ getOverallRating($product->reviews)[0] }} <small>({{ count($product->reviews) }})</small></span>
                        @endif
                    </span>
                    <span class="ml-plist__price">
                        <x-lk.price :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')"
                                    :before="getProductPriceByType(product: $product, type: 'discount', result: 'value') > 0 ? webCurrencyConverter(amount: $product->unit_price) : null" />
                    </span>
                </a>
            </li>
        @endforeach
    </ol>
</div>

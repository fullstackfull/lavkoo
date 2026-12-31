{{-- The running flash deal: the lamp card with its clock and three of its products, and all of them on the shelf below. --}}
@php
    $__deal = $web_config['flash_deals'];
    $__dealUrl = route('flash-deals', ['id' => $__deal['id']]);
    $__dealProducts = collect($flashDeal['flashDealProducts']);
@endphp
<section class="tbs is-home">
    <div class="container">
        <div class="ml-flash ml-flash--strip ml-reveal">
            <div class="ml-flash__copy">
                <h2>{{ $__deal->title }}</h2>
                <p>{{ translate('grab_the_best_offers_before_time_runs_out') }}</p>
                @include('theme-sections.partials.clock', ['end' => \Illuminate\Support\Carbon::parse($__deal['end_date'])->endOfDay()->getTimestamp()])
                @if ($web_config['flash_deals']->products_count > 0)
                    <a class="ml-btn" href="{{ $__dealUrl }}">{{ translate('shop_the_deal') }}</a>
                @endif
            </div>
            <div class="ml-flash__niches" aria-hidden="true">
                @foreach ($__dealProducts->take(3) as $product)
                    <a class="lk-arch" href="{{ route('product', $product->slug) }}" tabindex="-1"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '240px') }} alt="" width="240" height="300" loading="lazy" decoding="async"></a>
                @endforeach
            </div>
        </div>
        @include('theme-sections.partials.shelf', ['s' => [], 'rail' => true, 'id' => 'ml-home-flash', 'class' => 'ml-flash__shelf', 'products' => $__dealProducts, 'quickView' => true])
    </div>
</section>

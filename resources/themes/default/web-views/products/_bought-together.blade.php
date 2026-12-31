{{-- What goes with this product: what the merchant picked on its form or, where they picked nothing, what customers order alongside it. Each goes into the basket by the shop's own way, as from any other card. --}}
@php
    $__companions = app(\App\Services\Storefront\BoughtTogetherService::class)->for($product);
    $__pair = $__companions->isNotEmpty() && ($arrangement['bought_together'] ?? 'theme') === 'pair'
        ? app(\App\Services\Theme\ProductPairing::class)->of(product: $product, companions: $__companions)
        : [];
@endphp

@if ($__pair !== [])
    @include('web-views.products.partials._pair', ['pair' => $__pair])
@elseif ($__companions->isNotEmpty())
    <section class="bt-panel" @include('system-partials._counted-part', ['part' => 'bought-together']) aria-labelledby="bought-together-title">
        <h2 class="lk-said-over" id="bought-together-title">{{ translate('frequently_bought_together') }}</h2>
        <div class="bt-panel__rail" tabindex="0" role="group" aria-labelledby="bought-together-title">
            <div class="bt-panel__own" aria-hidden="true"><span class="lk-arch"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '180px') }} alt="" width="180" height="225" loading="lazy"></span><small>{{ translate('this_product') }}</small></div>
            @foreach ($__companions as $companion)
                @include('web-views.products.partials._low-card', ['product' => $companion])
            @endforeach
        </div>
    </section>
@endif

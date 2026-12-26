{{-- "Frequently bought together": the companions for this product, either the ones the merchant
     picked on the product form or — when they picked none — the products customers actually order
     alongside it. Each card adds straight to the cart through the storefront's own flow, so this
     panel behaves exactly like every other add-to-cart on the site. --}}
@php
    $__companions = app(\App\Services\Storefront\BoughtTogetherService::class)->for($product);
    $__pair = $__companions->isNotEmpty() && ($arrangement['bought_together'] ?? 'theme') === 'pair'
        ? app(\App\Services\Theme\ProductPairing::class)->of(product: $product, companions: $__companions)
        : [];
@endphp

@if ($__pair !== [])
    @include('web-views.products.partials._pair', ['pair' => $__pair])
@elseif ($__companions->isNotEmpty())
    <section class="bt-panel" aria-labelledby="bought-together-title">
        <header class="bt-panel__head">
            <span class="bt-panel__icon"><i class="fi fi-sr-sparkles"></i></span>
            <span>
                <h3 id="bought-together-title">{{ translate('frequently_bought_together') }}</h3>
                <p>{{ translate('recommended_products') }}</p>
            </span>
        </header>

        <div class="bt-panel__rail">
            @foreach ($__companions as $companion)
                @include('web-views.products.partials._low-card', ['product' => $companion])
            @endforeach
        </div>
    </section>
@endif

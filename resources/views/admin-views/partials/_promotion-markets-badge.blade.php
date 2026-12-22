{{-- The markets a stored promotion runs in, for its row in a list. Nothing while storefronts are off.
     Pass $promotionMarkets (the App\Services\Storefront\PromotionMarkets of its kind) and $promotion. --}}
@if ($promotionMarkets->applies())
    <span class="badge badge-soft-secondary">{{ implode(', ', $promotionMarkets->of($promotion)) ?: translate('every_market') }}</span>
@endif

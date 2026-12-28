{{-- Today's deal (Promotion -> Deal of the day), counting down to midnight because that is when it ends.
     split: words and clock across from the product's card. banner: the product large on a stage by night. card: one compact lamp card. --}}
@php($dotdStyle = $s['style'] ?? 'split')
<div class="ml-dotd ml-dotd--{{ $dotdStyle }} ml-reveal" @if ($dotdStyle === 'banner') data-lk-scheme="dark" @endif>
    <div class="ml-dotd__copy">
        <span class="ml-eyebrow">{{ $s['eyebrow'] ?: translate('deal_of_the_day') }}</span>
        <h2>{{ $s['title'] ?: ($dotd['deal']->title ?: $dotd['product']->name) }}</h2>
        @if ($s['countdown'] ?? true)
            @include('theme-sections.partials.clock', ['end' => now()->endOfDay()->getTimestamp(), 'withDays' => false])
        @endif
        <a class="ml-btn" href="{{ route('product', $dotd['product']->slug) }}">{{ translate('shop_the_deal') }}</a>
    </div>
    <div class="ml-dotd__card">
        @include('theme-sections.partials.product-card', ['product' => $dotd['product'], 'addToCart' => (bool) ($s['add_to_cart'] ?? true), 'wishlisted' => $__wishlisted])
    </div>
</div>

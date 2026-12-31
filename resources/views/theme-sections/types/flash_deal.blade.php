{{-- A flash deal (Promotion -> Flash deals) that counts down to its own end, and the products in it, so the lamp card sells and not only counts. The merchant picks a deal or leaves it on
     "whichever is running"; with no deal at all the section draws nothing rather than a dead clock.
     strip: the lamp card with three of its products in their niches. banner: a stage by night with the deal's own artwork behind it, or the niches where there is none. grid: every product at once under one line. --}}
@if ($deal)
    @php
        $dealStyle = $s['style'] ?? 'strip';
        $dealProducts = ($s['products'] ?? true) ? $__resolver->flashDealProducts($deal['id'], (int) ($s['limit'] ?? 10)) : collect();
        // Those in the niches come from the deal as well where the merchant shows no shelf under the card.
        $inNiches = $dealStyle === 'strip' || ($dealStyle === 'banner' && empty($deal['banner'])) ? ($dealProducts->isNotEmpty() ? $dealProducts : $__resolver->flashDealProducts($deal['id'], 3))->take(3) : collect();
        $dealRailId = 'ml-deal-' . ($__section['id'] ?? $loop->index);
    @endphp
    <div class="ml-flash ml-flash--{{ $dealStyle }} ml-reveal" @if ($dealStyle === 'banner') data-lk-scheme="dark" @endif>
        @if ($dealStyle === 'banner' && !empty($deal['banner']))
            <img class="ml-flash__ground" src="{{ $deal['banner'] }}" alt="" loading="lazy" decoding="async">
        @endif
        <div class="ml-flash__copy">
            <h3>{{ $s['title'] ?: ($deal['title'] ?: translate('flash_deals')) }}</h3>
            <p>{{ $s['subtitle'] ?: translate('grab_the_best_offers_before_time_runs_out') }}</p>
            @if (($s['countdown'] ?? true) && $deal['end_timestamp'])
                @include('theme-sections.partials.clock', ['end' => (int) $deal['end_timestamp']])
            @endif
            @if ($deal['url'])<a href="{{ $deal['url'] }}" class="ml-btn">{{ translate('shop_the_deal') }}</a>@endif
        </div>
        @if ($inNiches->isNotEmpty())
            <div class="ml-flash__niches" aria-hidden="true">
                @foreach ($inNiches as $product)
                    <a class="lk-arch" href="{{ route('product', $product->slug) }}" tabindex="-1"><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '240px') }} alt="" width="240" height="300" loading="lazy" decoding="async"></a>
                @endforeach
            </div>
        @endif
    </div>
    @if ($dealProducts->isNotEmpty())
        @include('theme-sections.partials.shelf', ['rail' => $dealStyle !== 'grid', 'id' => $dealRailId, 'class' => 'ml-flash__shelf', 'products' => $dealProducts])
    @endif
@endif

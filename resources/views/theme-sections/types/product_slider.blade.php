{{-- Five presentations of one shelf, because the right one depends on what is sold: a row for browsing, columns for comparing, a peeking carousel that says "there is more", a spotlight
     when one product carries the section, and a list where the brand and the price beside the name decide. --}}
@php
    // The shell already resolved this list for the readiness gate; the fallback covers any caller that renders this view outside the shell.
    $products = collect($sliderProducts ?? $__resolver->products($s)->all());
    $railStyle = $s['style'] ?? 'rail';
    $isRail = in_array($railStyle, ['rail', 'carousel'], true);
    $railId = 'ml-rail-' . ($__section['id'] ?? $loop->index);
    $railAutoplay = $isRail && ($s['autoplay'] ?? false);
@endphp
@if ($products->isNotEmpty())
    @include('theme-sections.partials.heading', ['head' => [
        'eyebrow' => translate('curated_for_you'),
        'way' => ($s['view_all'] ?? true) ? $viewAllUrl : null,
        'row' => $isRail && ($s['arrows'] ?? true) ? $railId : null,
        'pause' => $railAutoplay,
    ]])

    @if ($railStyle === 'spotlight')
        {{-- The first product is the section; the others are what else is in the family. --}}
        <div class="ml-spotlight">
            <div class="ml-spotlight__hero ml-reveal">
                @include('theme-sections.partials.product-card', ['product' => $products->first(), 'addToCart' => (bool) ($s['add_to_cart'] ?? true), 'wishlisted' => $__wishlisted])
            </div>
            @include('theme-sections.partials.shelf', ['rail' => false, 'products' => $products->slice(1), 'class' => 'ml-spotlight__rest'])
        </div>
    @elseif ($railStyle === 'list')
        <ul class="ml-plist">
            @foreach ($products as $product)
                <li class="ml-reveal">
                    <a class="ml-plist__row" href="{{ route('product', ['slug' => $product->slug]) }}">
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" width="84" height="96" loading="lazy" decoding="async">
                        <span class="ml-plist__body">
                            @if (!empty($product->brand?->name))<small>{{ $product->brand->name }}</small>@endif
                            <b>{{ $product->name }}</b>
                        </span>
                        <x-lk.price class="ml-plist__price" :now="webCurrencyConverter(amount: getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'value'))" />
                    </a>
                </li>
            @endforeach
        </ul>
    @else
        {{-- A style that is no longer offered lands here rather than on a blank row: columns need nothing. --}}
        @include('theme-sections.partials.shelf', [
            'rail' => $isRail, 'id' => $isRail ? $railId : null, 'class' => $railStyle === 'carousel' ? 'is-peek' : '', 'products' => $products,
            'goes' => $railAutoplay ? max(2000, (int) ($s['interval'] ?? 4000)) : null,
        ])
        @if ($isRail && ($s['pagination'] ?? false))
            <div class="ml-rail-dots" data-ml-rail-dots="{{ $railId }}"></div>
        @endif
    @endif
@endif

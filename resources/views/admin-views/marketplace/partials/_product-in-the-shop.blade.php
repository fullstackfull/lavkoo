{{-- The product as somebody who wants to buy it meets it: the picture in the niche, its name, its price and what the shop says of it. --}}
@php
    $pictures = array_values(array_filter($product->images_full_url, static fn (mixed $picture): bool => is_array($picture) && !empty($picture['path'])));
    $told = trim(html_entity_decode(strip_tags((string) $product->details)));
    $before = productMoney(product: $product, amount: $product->unit_price);
    $now = getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string', price: $product->unit_price, from: 'panel');
@endphp
<article class="k-inshop">
    <p class="k-inshop__as">{{ translate('this_is_how_a_customer_sees_it') }}</p>
    <figure>
        <img class="k-inshop__niche" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="360" height="440">
        @if ($pictures)
            <figcaption>
                @foreach (array_slice($pictures, 0, 5) as $picture)
                    <a href="{{ $picture['path'] }}" target="_blank" rel="noopener" aria-label="{{ translate('pictures') }} {{ $loop->iteration }}"><img src="{{ $picture['path'] }}" alt="" width="52" height="52" loading="lazy"></a>
                @endforeach
            </figcaption>
        @endif
    </figure>
    <div class="k-inshop__said">
        @if ($product->brand)<p class="k-inshop__brand"><bdi>{{ $product->brand->default_name }}</bdi></p>@endif
        <h2><bdi>{{ $product->name }}</bdi></h2>
        <p class="k-inshop__price"><b class="k-num">{{ $now }}</b>@if ($now !== $before) <del class="k-num">{{ $before }}</del>@endif</p>
        @if ($told !== '')
            <details class="k-inshop__told" @if (mb_strlen($told) < 320) open @endif>
                <summary>{{ translate('description') }}</summary>
                <p dir="auto">{{ $told }}</p>
            </details>
        @endif
        <ul class="k-inshop__facts">
            <li class="{{ $pictures ? 'is-there' : '' }}">@if ($pictures){{ translate('pictures') }} <b class="k-num">{{ count($pictures) }}</b>@else{{ translate('no_picture') }}@endif</li>
            <li class="{{ $told !== '' ? 'is-there' : '' }}">@if ($told !== ''){{ translate('words_in_the_description') }} <b class="k-num">{{ count(preg_split('/\s+/u', $told)) }}</b>@else{{ translate('no_description') }}@endif</li>
            <li class="{{ $product->category ? 'is-there' : '' }}">{{ translate('category') }} <b dir="auto">{{ $product->category?->default_name ?? '—' }}</b></li>
        </ul>
        <x-k.facts lines>@include('admin-views.product.partials._same-barcode')</x-k.facts>
        <p class="k-inshop__shop">
            @if ($product->added_by === 'seller' && $product->seller?->shop)
                <x-k.icon name="store" :size="16" /><span dir="auto">{{ $product->seller->shop->name }}</span>
            @else
                <x-k.icon name="store" :size="16" /><span>{{ translate('inhouse_shop') }}</span>
            @endif
            <a href="{{ route('admin.products.view', ['addedBy' => $product->added_by === 'seller' ? 'vendor' : 'in-house', 'id' => $product->id]) }}">{{ translate('view') }} <span class="k-num">#{{ $product->id }}</span></a>
        </p>
    </div>
</article>

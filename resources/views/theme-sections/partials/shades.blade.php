{{-- How many colours a product comes in. The look of the shop says whether they are counted, shown as dots, picked further down the card or left out. One colour is no choice, and what is sold out offers none. --}}
@inject('__card', 'App\Services\Theme\ProductCard')
@php
    $shades = $__card::isSoldOut(product: $product) || $__card->choice(component: 'shades') === 'pick' ? [] : (json_decode($product->colors ?? '[]') ?: []);
    $shadesDrawn = array_slice(array: preg_grep(pattern: '/^#[0-9a-f]{3,8}$/i', array: $shades), offset: 0, length: 4);
@endphp
@if (count($shades) > 1)
    <span class="lk-shades">
        <span class="lk-shades__count">{{ translate('shades') }}: {{ count($shades) }}</span>
        <span class="lk-shades__dots" role="img" aria-label="{{ translate('shades') }}: {{ count($shades) }}">
            @foreach ($shadesDrawn as $shade)<i style="background:{{ $shade }}"></i>@endforeach
            @if (count($shades) > count($shadesDrawn))<b><bdi dir="ltr">+{{ count($shades) - count($shadesDrawn) }}</bdi></b>@endif
        </span>
    </span>
@endif

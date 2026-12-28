{{-- Buy the set: the picked products standing together, what they cost as a set, and one button that puts every one of them into the basket. --}}
<div class="ml-bundle ml-reveal">
    <div class="ml-bundle__items">
        @foreach ($set['products'] as $product)
            {{-- One form per product, shaped like the card's, so the button uses the storefront's own cart endpoint. --}}
            <form class="ml-bundle__form d-none">
                @csrf
                <input type="hidden" name="id" value="{{ $product->id }}">
                <input type="hidden" name="quantity" value="{{ max(1, (int) $product->minimum_order_qty) }}">
            </form>
            <a class="ml-bundle__item" href="{{ route('product', $product->slug) }}">
                <span class="lk-arch"><img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'product') }}" alt="" width="240" height="300" loading="lazy" decoding="async"></span>
                <span class="ml-bundle__name">{{ $product->name }}</span>
            </a>
            @if (!$loop->last)<span class="ml-bundle__plus" aria-hidden="true"><x-lk.icon name="plus" /></span>@endif
        @endforeach
    </div>
    <div class="ml-bundle__foot">
        <div class="ml-bundle__head">
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            <h2>{{ $s['title'] ?: translate('buy_the_set') }}</h2>
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
        </div>
        <div class="ml-bundle__price">
            <b>{{ webCurrencyConverter(amount: $set['discounted']) }}</b>
            @if ($set['saved'] > 0)
                <del>{{ webCurrencyConverter(amount: $set['total']) }}</del>
                @if ($set['percent'] > 0)<span class="ml-off"><bdi dir="ltr">-{{ $set['percent'] }}%</bdi></span>@endif
            @endif
        </div>
        <button type="button" class="ml-btn" data-ml-bundle data-busy="{{ translate('adding') }}...">{{ $s['button_text'] ?: translate('add_the_set_to_cart') }}</button>
    </div>
</div>
